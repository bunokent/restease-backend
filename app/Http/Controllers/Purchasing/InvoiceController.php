<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputePaymentBatchTotals;
use App\Actions\RecomputePurchaseOrderNetTotals;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordInvoiceRequest;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\InvoiceUpdate;
use App\Models\PaymentBatch;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class InvoiceController extends ApiController
{
    /**
     * The net_15 deliveries the property custodian invoices. Each delivery
     * carries its invoice (if one has been recorded) so the tab can show a
     * View / Record Invoice action per row.
     */
    public function netDeliveries(HttpRequest $request): JsonResponse
    {
        $search = $request->query('search', '');
        $filter = $request->query('filter', 'all');

        $query = Delivery::with([
            'purchaseOrder.supplier',
            'deliveryItems.purchaseItem.itemDetail.item',
            'invoice',
            // Lets the row derive a "batched"/"payment_in_progress" status.
            'invoice.paymentBatch',
        ])
            ->where('type', 'inbound')
            ->whereHas('purchaseOrder', fn ($builder) => $builder->where('payment_terms', 'net_15'));

        if (! empty($search)) {
            $term = strtolower($search);
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(delivery_number) LIKE ?', [$term.'%'])
                    ->orWhereHas('purchaseOrder', fn ($po) => $po->whereRaw('LOWER(po_number) LIKE ?', [$term.'%']));
            });
        }

        if ($filter === 'invoiced') {
            $query->whereHas('invoice');
        } elseif ($filter === 'uninvoiced') {
            $query->whereDoesntHave('invoice');
        }

        $deliveries = $query->orderByDesc('delivered_at')->paginate(8);

        $statsScoped = fn () => Delivery::query()
            ->where('type', 'inbound')
            ->whereHas('purchaseOrder', fn ($builder) => $builder->where('payment_terms', 'net_15'));

        $stats = [
            'total' => $statsScoped()->count(),
            'invoiced' => $statsScoped()->whereHas('invoice')->count(),
            'uninvoiced' => $statsScoped()->whereDoesntHave('invoice')->count(),
            'invoiced_amount' => (float) Invoice::query()->sum('total'),
        ];

        return $this->ok('Net 15 deliveries fetched successfully.', [
            ...$deliveries->toArray(),
            'stats' => $stats,
        ]);
    }

    /**
     * Everything the record-invoice dialog needs: the delivery lines with their
     * ordered quantity and unit price (read-only), so the client can compute the
     * subtotal and the automatic tax while the custodian only edits shipping.
     */
    public function form(string $deliveryId): JsonResponse
    {
        if (! Str::isUuid($deliveryId)) {
            return $this->badRequest('Invalid delivery ID');
        }

        $delivery = Delivery::with([
            'purchaseOrder.supplier',
            'deliveryItems.purchaseItem.itemDetail.item',
            'invoice',
        ])->find($deliveryId);

        if (! $delivery) {
            return $this->notFound('Delivery not found');
        }

        if ($delivery->type !== 'inbound') {
            return $this->badRequest('Only inbound deliveries can be invoiced.');
        }

        if ($delivery->invoice) {
            return $this->badRequest('This delivery already has an invoice.');
        }

        $items = $delivery->deliveryItems->map(function ($deliveryItem) {
            $purchaseItem = $deliveryItem->purchaseItem;
            $unitPrice = (float) ($purchaseItem?->unit_price ?? 0);
            $quantity = (float) $deliveryItem->quantity;

            return [
                'id' => $deliveryItem->id,
                'purchase_item_id' => $deliveryItem->purchase_item_id,
                'name' => $purchaseItem?->itemDetail?->item?->name,
                'description' => $purchaseItem?->itemDetail?->description,
                'unit' => $purchaseItem?->itemDetail?->item?->unit,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => round($quantity * $unitPrice, 2),
            ];
        })->values();

        return $this->ok('Invoice form loaded.', [
            'delivery' => [
                'id' => $delivery->id,
                'delivery_number' => $delivery->delivery_number,
                'delivered_at' => $delivery->delivered_at,
                'purchase_order' => [
                    'id' => $delivery->purchaseOrder?->id,
                    'po_number' => $delivery->purchaseOrder?->po_number,
                    'tax_percentage' => (float) ($delivery->purchaseOrder?->tax_percentage ?? 0),
                    'payment_terms' => $delivery->purchaseOrder?->payment_terms,
                ],
                'supplier' => $delivery->purchaseOrder?->supplier ? [
                    'id' => $delivery->purchaseOrder->supplier->id,
                    'name' => $delivery->purchaseOrder->supplier->name,
                ] : null,
            ],
            'items' => $items,
            'sub_total' => round((float) $items->sum('total'), 2),
        ]);
    }

    public function store(RecordInvoiceRequest $request, string $deliveryId): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($deliveryId)) {
            return $this->badRequest('Invalid delivery ID');
        }

        $delivery = Delivery::with([
            'purchaseOrder',
            'deliveryItems.purchaseItem',
            'invoice',
        ])->find($deliveryId);

        if (! $delivery) {
            return $this->notFound('Delivery not found');
        }

        if ($delivery->type !== 'inbound') {
            return $this->badRequest('Only inbound deliveries can be invoiced.');
        }

        if ($delivery->invoice) {
            return $this->badRequest('This delivery already has an invoice.');
        }

        $purchaseOrder = $delivery->purchaseOrder;

        if (! $purchaseOrder || $purchaseOrder->payment_terms !== 'net_15') {
            return $this->badRequest('Invoices can only be recorded for net_15 deliveries.');
        }

        $subTotal = round((float) $delivery->deliveryItems->sum(
            fn ($item) => (float) $item->quantity * (float) ($item->purchaseItem?->unit_price ?? 0)
        ), 2);

        // Tax is automatic: the delivery's billed subtotal at the order's tax
        // rate. The delivered quantity may be short of the ordered quantity, so
        // the order's flat tax amount would not match what is invoiced.
        $taxAmount = round($subTotal * ((float) ($purchaseOrder->tax_percentage ?? 0) / 100), 2);
        $shippingCost = round((float) ($data['shipping_cost'] ?? 0), 2);
        $total = round($subTotal + $taxAmount + $shippingCost, 2);
        $actor = Auth::user()?->employee;

        $filePath = null;
        $fileUrl = null;
        $fileName = null;

        if ($request->hasFile('invoice_file')) {
            $file = $request->file('invoice_file');
            $filePath = $file->store('invoices', 'public');
            $fileUrl = Storage::disk('public')->url($filePath);
            $fileName = $file->getClientOriginalName();
        }

        try {
            $invoice = DB::transaction(function () use (
                $delivery,
                $purchaseOrder,
                $data,
                $subTotal,
                $taxAmount,
                $shippingCost,
                $total,
                $filePath,
                $fileUrl,
                $fileName,
                $actor
            ) {
                $invoice = Invoice::create([
                    'invoice_number' => trim($data['invoice_number']),
                    'supplier_id' => $purchaseOrder->supplier_id,
                    'delivery_id' => $delivery->id,
                    'purchase_order_id' => $purchaseOrder->id,
                    'recorded_by' => $actor?->id,
                    'invoice_file' => $filePath,
                    'invoice_file_url' => $fileUrl,
                    'invoice_file_name' => $fileName,
                    'sub_total' => $subTotal,
                    'tax_amount' => $taxAmount,
                    'shipping_cost' => $shippingCost,
                    'total' => $total,
                    'remaining_balance' => $total,
                    'payment_status' => 'pending',
                    // The invoice is issued at the delivery moment; the batch
                    // window and interest are based on this.
                    'issued_at' => $delivery->delivered_at,
                ]);

                // Fold the invoice into an open batch whose window covers the
                // invoice's issue moment, then refresh both roll-ups.
                $batch = $this->openBatchFor($purchaseOrder->supplier_id, Carbon::parse($delivery->delivered_at));

                if ($batch) {
                    $invoice->update(['payment_batch_id' => $batch->id]);
                    app(RecomputePaymentBatchTotals::class)->execute($batch);
                }

                app(RecomputePurchaseOrderNetTotals::class)->execute($purchaseOrder);

                InvoiceUpdate::record(
                    $invoice,
                    'recorded',
                    $actor,
                    $this->invoiceRecordedChanges($invoice)
                );

                return $invoice;
            });
        } catch (Throwable $e) {
            if ($filePath) {
                Storage::disk('public')->delete($filePath);
            }

            Log::error('Failed to record invoice', [
                'delivery_id' => $deliveryId,
                'message' => $e->getMessage(),
            ]);

            return $this->internalServerError('Failed to record the invoice.');
        }

        $invoice->load(['delivery.purchaseOrder.supplier', 'paymentBatch', 'recordedBy', 'updates.editedBy']);

        return $this->created('Invoice recorded successfully.', $invoice);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid invoice ID');
        }

        $invoice = Invoice::with([
            'delivery.deliveryItems.purchaseItem.itemDetail.item',
            'delivery.purchaseOrder.supplier',
            'purchaseOrder.supplier',
            'paymentBatch',
            'recordedBy',
            'updates.editedBy',
        ])->find($id);

        if (! $invoice) {
            return $this->notFound('Invoice not found');
        }

        return $this->ok('Invoice fetched successfully.', $invoice);
    }

    /**
     * The active (not-yet-paid) batch for a supplier whose window covers the
     * given moment.
     *
     * @param  \Illuminate\Support\Carbon  $moment  The moment to check against the batch window
     */
    private function openBatchFor(string $supplierId, Carbon $moment): ?PaymentBatch
    {
        return PaymentBatch::where('supplier_id', $supplierId)
            ->whereIn('status', ['pending', 'partially_paid'])
            ->get()
            ->first(function (PaymentBatch $batch) use ($moment) {
                $start = $batch->start_date->copy()->startOfDay();
                $end = $batch->end_date->copy()->endOfDay();

                return $moment->betweenIncluded($start, $end);
            });
    }

    /**
     * Build the initial history entry for a newly recorded invoice.
     *
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string}>
     */
    private function invoiceRecordedChanges(Invoice $invoice): array
    {
        $changes = [
            [
                'field' => 'sub_total',
                'label' => 'Subtotal',
                'from' => null,
                'to' => $this->formatInvoiceValue($invoice->sub_total, 'money'),
            ],
            [
                'field' => 'tax_amount',
                'label' => 'Tax Amount',
                'from' => null,
                'to' => $this->formatInvoiceValue($invoice->tax_amount, 'money'),
            ],
            [
                'field' => 'shipping_cost',
                'label' => 'Shipping Cost',
                'from' => null,
                'to' => $this->formatInvoiceValue($invoice->shipping_cost, 'money'),
            ],
            [
                'field' => 'total',
                'label' => 'Total',
                'from' => null,
                'to' => $this->formatInvoiceValue($invoice->total, 'money'),
            ],
        ];

        if ($invoice->invoice_file_name) {
            $changes[] = [
                'field' => 'invoice_file',
                'label' => 'Invoice File',
                'from' => null,
                'to' => $invoice->invoice_file_name,
            ];
        }

        return $changes;
    }

    private function formatInvoiceValue(mixed $value, string $format = 'text'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($format) {
            'money' => '₱'.number_format((float) $value, 2),
            'status' => match ((string) $value) {
                'paid' => 'Paid',
                'ongoing' => 'Partially paid',
                'pending' => 'Pending',
                default => Str::headline((string) $value),
            },
            default => (string) $value,
        };
    }
}
