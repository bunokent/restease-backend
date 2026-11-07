<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputePaymentBatchTotals;
use App\Actions\RecomputePurchaseOrderNetTotals;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordInvoiceRequest;
use App\Http\Requests\Purchasing\UpdateInvoiceRequest;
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
     * subtotal while the custodian only edits tax and shipping.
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

        $taxAmount = round((float) ($data['tax_amount'] ?? 0), 2);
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
     * Edit the invoice's tax, shipping cost or uploaded copy.
     *
     * The billed lines stay tied to the delivery, so the subtotal is recomputed
     * from them. Any amount already paid is preserved and the remaining balance,
     * payment status, batch and purchase-order totals are refreshed.
     */
    public function update(UpdateInvoiceRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid invoice ID');
        }

        $invoice = Invoice::with([
            'delivery.deliveryItems.purchaseItem',
            'purchaseOrder',
        ])->find($id);

        if (! $invoice) {
            return $this->notFound('Invoice not found');
        }

        if ($invoice->payment_status === 'paid') {
            return $this->badRequest('Paid invoices can no longer be edited.');
        }

        $data = $request->validated();

        $subTotal = round((float) $invoice->delivery->deliveryItems->sum(
            fn ($item) => (float) $item->quantity * (float) ($item->purchaseItem?->unit_price ?? 0)
        ), 2);

        $taxAmount = round((float) ($data['tax_amount'] ?? $invoice->tax_amount), 2);
        $shippingCost = round((float) ($data['shipping_cost'] ?? $invoice->shipping_cost), 2);
        $total = round($subTotal + $taxAmount + $shippingCost, 2);

        // Keep what has already been paid and push the difference into the
        // remaining balance instead of resetting the invoice to unpaid.
        $paidAmount = max(0, round((float) $invoice->total - (float) $invoice->remaining_balance, 2));
        $remaining = max(0, round($total - $paidAmount, 2));
        $paymentStatus = $remaining <= 0 && $paidAmount > 0
            ? 'paid'
            : ($paidAmount > 0 ? 'ongoing' : 'pending');

        $actor = Auth::user()?->employee;

        $removeFile = $request->boolean('remove_invoice_file');

        $newFilePath = null;
        $newFileUrl = null;
        $newFileName = null;

        if ($request->hasFile('invoice_file')) {
            $file = $request->file('invoice_file');

            // A re-upload only counts as a change when its bytes differ from the
            // copy already on file. Comparing content (not just the file name)
            // means re-saving the very same document — even renamed — is left
            // alone rather than logged as an edit.
            $oldPath = $invoice->invoice_file;
            $oldHash = ($oldPath && Storage::disk('public')->exists($oldPath))
                ? hash('sha256', Storage::disk('public')->get($oldPath))
                : null;
            $uploadedHash = hash_file('sha256', $file->getRealPath());

            if ($oldHash === null || $oldHash !== $uploadedHash) {
                $newFilePath = $file->store('invoices', 'public');
                $newFileUrl = Storage::disk('public')->url($newFilePath);
                $newFileName = $file->getClientOriginalName();
            }
        }

        // Resolve the copy that should end up on the invoice: a genuinely
        // changed upload wins, then an explicit removal clears it, otherwise the
        // existing copy is left untouched.
        $fileTouched = $newFilePath !== null || $removeFile;
        $finalFilePath = $newFilePath ?? ($removeFile ? null : $invoice->invoice_file);
        $finalFileUrl = $newFilePath ? $newFileUrl : ($removeFile ? null : $invoice->invoice_file_url);
        $finalFileName = $newFilePath ? $newFileName : ($removeFile ? null : $invoice->invoice_file_name);

        $changes = $this->invoiceUpdateChanges($invoice, [
            'sub_total' => $subTotal,
            'tax_amount' => $taxAmount,
            'shipping_cost' => $shippingCost,
            'total' => $total,
            'remaining_balance' => $remaining,
            'payment_status' => $paymentStatus,
        ], $finalFileName, $fileTouched);

        $oldFilePath = $invoice->invoice_file;

        try {
            DB::transaction(function () use (
                $invoice,
                $subTotal,
                $taxAmount,
                $shippingCost,
                $total,
                $remaining,
                $paymentStatus,
                $finalFilePath,
                $finalFileUrl,
                $finalFileName,
                $changes,
                $actor
            ) {
                $invoice->update([
                    'sub_total' => $subTotal,
                    'tax_amount' => $taxAmount,
                    'shipping_cost' => $shippingCost,
                    'total' => $total,
                    'remaining_balance' => $remaining,
                    'payment_status' => $paymentStatus,
                    'paid_at' => $paymentStatus === 'paid'
                        ? ($invoice->paid_at ?? now())
                        : null,
                    'invoice_file' => $finalFilePath,
                    'invoice_file_url' => $finalFileUrl,
                    'invoice_file_name' => $finalFileName,
                ]);

                if ($changes !== []) {
                    InvoiceUpdate::record($invoice->refresh(), 'updated', $actor, $changes);
                }

                if ($invoice->payment_batch_id) {
                    $batch = PaymentBatch::find($invoice->payment_batch_id);

                    if ($batch) {
                        app(RecomputePaymentBatchTotals::class)->execute($batch);
                    }
                }

                if ($invoice->purchaseOrder) {
                    app(RecomputePurchaseOrderNetTotals::class)->execute($invoice->purchaseOrder);
                }
            });
        } catch (Throwable $e) {
            if ($newFilePath) {
                Storage::disk('public')->delete($newFilePath);
            }

            Log::error('Failed to update invoice', [
                'invoice_id' => $id,
                'message' => $e->getMessage(),
            ]);

            return $this->internalServerError('Failed to update the invoice.');
        }

        // Drop the previous copy once it has been replaced or explicitly removed.
        if ($fileTouched && $oldFilePath && $oldFilePath !== $newFilePath) {
            Storage::disk('public')->delete($oldFilePath);
        }

        $invoice->load([
            'delivery.deliveryItems.purchaseItem.itemDetail.item',
            'delivery.purchaseOrder.supplier',
            'purchaseOrder.supplier',
            'paymentBatch',
            'recordedBy',
            'updates.editedBy',
        ]);

        return $this->ok('Invoice updated successfully.', $invoice);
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
                $cutoff = Carbon::parse(
                    $batch->end_date->toDateString().' '.($batch->cutoff_time ?: '23:59:59')
                );

                return $moment->betweenIncluded($start, $cutoff);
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

    /**
     * Build the diff for an invoice edit.
     *
     * @param  array<string, mixed>  $incoming
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string}>
     */
    private function invoiceUpdateChanges(
        Invoice $invoice,
        array $incoming,
        ?string $finalFileName,
        bool $fileTouched = false
    ): array {
        $fields = [
            'sub_total' => ['label' => 'Subtotal', 'format' => 'money'],
            'tax_amount' => ['label' => 'Tax Amount', 'format' => 'money'],
            'shipping_cost' => ['label' => 'Shipping Cost', 'format' => 'money'],
            'total' => ['label' => 'Total', 'format' => 'money'],
            'remaining_balance' => ['label' => 'Remaining Balance', 'format' => 'money'],
            'payment_status' => ['label' => 'Payment Status', 'format' => 'status'],
        ];

        $changes = [];

        foreach ($fields as $field => $meta) {
            $from = $this->formatInvoiceValue($invoice->getAttribute($field), $meta['format']);
            $to = $this->formatInvoiceValue($incoming[$field], $meta['format']);

            if ($from === $to) {
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $meta['label'],
                'from' => $from,
                'to' => $to,
            ];
        }

        if ($fileTouched) {
            $changes[] = [
                'field' => 'invoice_file',
                'label' => 'Invoice File',
                'from' => $invoice->invoice_file_name ?: null,
                'to' => $finalFileName,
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
