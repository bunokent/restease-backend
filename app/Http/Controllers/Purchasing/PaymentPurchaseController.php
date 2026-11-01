<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordPurchaseOrderPaymentRequest;
use App\Http\Requests\Purchasing\RecordPurchasePaymentRequest;
use App\Models\CashDisbursementRequest;
use App\Models\DeliveryItem;
use App\Models\PaymentBatch;
use App\Models\PaymentPurchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchasePaymentLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PaymentPurchaseController extends ApiController
{
    /**
     * Units counted in whole numbers — a fractional payment quantity for these
     * would be meaningless, so the request validates it as an integer.
     */
    private const DISCRETE_UNITS = ['piece', 'box', 'pack', 'set', 'roll', 'sheet', 'bundle'];

    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'all');
        $search = $request->query('search', '');
        $year = $request->query('year', 'all');
        $month = $request->query('month', 'all');
        $paymentTerms = $request->query('payment_terms', 'all');

        $query = PurchaseOrder::with([
            'supplier',
            'paymentPurchases.recordedBy',
            'purchaseItems.itemDetail.item',
            'cashDisbursements',
        ]);

        // Only orders that have entered the payment lifecycle are payable.
        $query->whereNotNull('payment_status');

        if (in_array($status, ['pending', 'ongoing', 'paid'], true)) {
            $query->where('payment_status', $status);
        }

        if ($paymentTerms !== 'all' && ! empty($paymentTerms)) {
            $query->where('payment_terms', $paymentTerms);
        }

        if (! empty($search)) {
            $query->whereRaw('LOWER(po_number) LIKE ?', [strtolower($search).'%']);
        }

        if ($year !== 'all' && ! empty($year)) {
            $query->whereYear('completed_at', $year);
        }

        if ($month !== 'all' && ! empty($month)) {
            $monthMap = [
                'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
                'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
                'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
            ];
            $monthNum = $monthMap[strtolower(trim($month))] ?? (is_numeric($month) ? (int) $month : null);
            if ($monthNum) {
                $query->whereMonth('completed_at', $monthNum);
            }
        }

        $purchaseOrders = $query->latest()->paginate(8);

        foreach ($purchaseOrders as $po) {
            // Spendable cash available to fund this order's payments.
            $po->setAttribute(
                'available_balance',
                (float) $po->cashDisbursements
                    ->whereIn('status', ['disbursed', 'completed'])
                    ->sum('balance')
            );

            $paid = (float) $po->paymentPurchases->sum('amount_paid');
            if ((float) $po->remaining_balance <= 0 && (float) $po->total > 0 && $paid < (float) $po->total) {
                $expectedRemaining = max(0, (float) $po->total - $paid);
                if ($expectedRemaining > 0) {
                    $po->remaining_balance = $expectedRemaining;
                    $po->saveQuietly();
                }
            }
        }

        $statsScoped = function () use ($paymentTerms) {
            $builder = PurchaseOrder::query();

            if ($paymentTerms !== 'all' && ! empty($paymentTerms)) {
                $builder->where('payment_terms', $paymentTerms);
            }

            return $builder;
        };

        $stats = [
            'total' => $statsScoped()->whereNotNull('payment_status')->count(),
            'pending' => $statsScoped()->where('payment_status', 'pending')->count(),
            'ongoing' => $statsScoped()->where('payment_status', 'ongoing')->count(),
            'paid' => $statsScoped()->where('payment_status', 'paid')->count(),
            'total_remaining' => (float) $statsScoped()
                ->whereIn('payment_status', ['pending', 'ongoing'])
                ->sum('remaining_balance'),
        ];

        return $this->ok('Purchase payments fetched successfully.', [
            ...$purchaseOrders->toArray(),
            'stats' => $stats,
        ]);
    }

    /**
     * Form data for recording a pay-on-purchase payment: the order, its
     * supplier, and every item with the quantity actually delivered (net of
     * returns) so the dialog can cap what may be paid for.
     */
    public function createIndex(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase Order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'supplier',
            'purchaseItems.itemDetail.item',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        $itemIds = $purchaseOrder->purchaseItems->pluck('id');

        // Net delivered quantity per purchase item (quantity - returned),
        // summed over every delivery.
        $delivered = DeliveryItem::query()
            ->whereIn('purchase_item_id', $itemIds)
            ->get()
            ->groupBy('purchase_item_id')
            ->map(fn ($items) => $items->sum(
                fn (DeliveryItem $item) => (float) $item->quantity - (float) $item->quantity_returned
            ));

        // Quantity already covered by recorded payment lines for this order.
        $paid = PurchasePaymentLine::whereIn('purchase_item_id', $itemIds)
            ->whereHas('paymentPurchase', fn ($query) => $query->where('purchase_order_id', $purchaseOrder->id))
            ->get()
            ->groupBy('purchase_item_id')
            ->map(fn ($lines) => $lines->sum(fn (PurchasePaymentLine $line) => (float) $line->quantity));

        $items = $purchaseOrder->purchaseItems
            ->map(function (PurchaseItem $item) use ($delivered, $paid) {
                $deliveredQty = (float) ($delivered[$item->id] ?? 0);
                $paidQty = (float) ($paid[$item->id] ?? 0);

                return [
                    'id' => $item->id,
                    'name' => $item->itemDetail?->item?->name,
                    'description' => $item->itemDetail?->description,
                    'unit' => $item->itemDetail?->item?->unit,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'delivered_quantity' => $deliveredQty,
                    'paid_quantity' => $paidQty,
                    // What is still payable after previous payments.
                    'remaining_quantity' => max(0, $deliveredQty - $paidQty),
                ];
            })
            ->values();

        return $this->ok('Payment form data loaded.', [
            'purchase_order' => [
                'id' => $purchaseOrder->id,
                'po_number' => $purchaseOrder->po_number,
                'payment_method' => $purchaseOrder->payment_method,
                'payment_terms' => $purchaseOrder->payment_terms,
                'total' => (float) $purchaseOrder->total,
                'tax_amount' => (float) $purchaseOrder->tax_amount,
                'shipping_charge' => (float) $purchaseOrder->shipping_charge,
                'remaining_balance' => (float) $purchaseOrder->remaining_balance,
                'available_balance' => $this->availableDisbursedBalance($purchaseOrder),
                'supplier' => $purchaseOrder->supplier ? [
                    'id' => $purchaseOrder->supplier->id,
                    'name' => $purchaseOrder->supplier->name,
                ] : null,
            ],
            'items' => $items,
        ]);
    }

    public function store(RecordPurchaseOrderPaymentRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase Order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems.itemDetail.item', 'paymentPurchases'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if (! in_array($purchaseOrder->payment_status, ['pending', 'ongoing'], true)) {
            return $this->badRequest('Payments can only be recorded for approved purchase orders.');
        }

        // Payments are funded by the order's cash disbursements — the money has
        // to actually be disbursed before anything can be paid out.
        $availableBalance = $this->availableDisbursedBalance($purchaseOrder);

        if ($availableBalance <= 0) {
            return $this->badRequest('The linked cash disbursement has not been disbursed yet.');
        }

        $paidSum = (float) $purchaseOrder->paymentPurchases->sum('amount_paid');
        $remainingBalance = (float) $purchaseOrder->remaining_balance;

        if ($remainingBalance <= 0 && (float) $purchaseOrder->total > 0) {
            $remainingBalance = max(0, (float) $purchaseOrder->total - $paidSum);
            $purchaseOrder->update(['remaining_balance' => $remainingBalance]);
        }

        // Guard every line: the item must belong to this order, and the
        // quantity may not exceed what has actually been delivered.
        $ownedItems = $purchaseOrder->purchaseItems->keyBy('id');

        $lineErrors = [];

        foreach ($data['lines'] as $index => $line) {
            $purchaseItemId = (int) $line['purchase_item_id'];
            $quantity = (float) $line['quantity'];

            if (! $ownedItems->has($purchaseItemId)) {
                $lineErrors["lines.{$index}.purchase_item_id"] = ['This item does not belong to the purchase order.'];

                continue;
            }

            // Quantity granularity follows the item's unit: discrete units
            // (piece, set, box…) only accept whole numbers.
            $unit = strtolower((string) $ownedItems->get($purchaseItemId)?->itemDetail?->item?->unit);

            if (in_array($unit, self::DISCRETE_UNITS, true) && floor($quantity) !== $quantity) {
                $lineErrors["lines.{$index}.quantity"] = [
                    "This item is measured in {$unit}, so the quantity must be a whole number.",
                ];

                continue;
            }

            $delivered = (float) DeliveryItem::where('purchase_item_id', $purchaseItemId)
                ->get()
                ->sum(fn (DeliveryItem $item) => (float) $item->quantity - (float) $item->quantity_returned);

            $alreadyPaid = (float) PurchasePaymentLine::where('purchase_item_id', $purchaseItemId)
                ->whereHas('paymentPurchase', fn ($query) => $query->where('purchase_order_id', $purchaseOrder->id))
                ->get()
                ->sum(fn (PurchasePaymentLine $line) => (float) $line->quantity);

            $remaining = max(0, $delivered - $alreadyPaid);

            if ($quantity > $remaining) {
                $lineErrors["lines.{$index}.quantity"] = [
                    'The quantity may not exceed the remaining payable quantity of '
                        .rtrim(rtrim(number_format($remaining, 2), '0'), '.').'.',
                ];
            }
        }

        if ($lineErrors !== []) {
            return $this->unprocessableEntity(['errors' => $lineErrors]);
        }

        $subtotal = collect($data['lines'])->sum(
            fn ($line) => (float) $line['quantity'] * (float) $line['unit_cost']
        );
        // Tax and shipping are taken straight from the purchase order.
        $taxAmount = (float) $purchaseOrder->tax_amount;
        $shippingCost = (float) $purchaseOrder->shipping_charge;
        $amountPaid = round($subtotal + $taxAmount + $shippingCost, 2);

        if ($amountPaid <= 0) {
            return $this->unprocessableEntity([
                'errors' => ['amount_paid' => ['The payment total must be greater than zero.']],
            ]);
        }

        if ($amountPaid > $availableBalance) {
            return $this->unprocessableEntity([
                'errors' => [
                    'amount_paid' => [
                        'The payment total may not exceed the available disbursed balance of ₱'
                            .number_format($availableBalance, 2).'.',
                    ],
                ],
            ]);
        }

        if ($amountPaid > $remainingBalance) {
            return $this->unprocessableEntity([
                'errors' => [
                    'amount_paid' => [
                        'The payment total may not exceed the remaining balance of ₱'
                            .number_format($remainingBalance, 2).'.',
                    ],
                ],
            ]);
        }

        $receiptPath = null;
        $receiptUrl = null;

        if ($request->hasFile('receipt_file')) {
            $receiptPath = $request->file('receipt_file')->store('purchase_payment_receipts', 'public');
            $receiptUrl = Storage::disk('public')->url($receiptPath);
        }

        try {
            DB::transaction(function () use (
                $purchaseOrder,
                $data,
                $amountPaid,
                $remainingBalance,
                $taxAmount,
                $shippingCost,
                $receiptPath,
                $receiptUrl
            ) {
                $payment = PaymentPurchase::create([
                    'purchase_order_id' => $purchaseOrder->id,
                    'amount_paid' => $amountPaid,
                    'tax_amount' => $taxAmount,
                    'shipping_cost' => $shippingCost,
                    // The payment follows the order's agreed method.
                    'payment_method' => $purchaseOrder->payment_method,
                    'reference_number' => $data['reference_number'] ?? null,
                    'receipt_number' => $data['receipt_number'],
                    'receipt_file' => $receiptPath,
                    'receipt_url' => $receiptUrl,
                    'notes' => $data['notes'] ?? null,
                    'paid_at' => $data['paid_at'],
                    'recorded_by' => Auth::user()->employee->id ?? null,
                ]);

                foreach ($data['lines'] as $line) {
                    $quantity = (float) $line['quantity'];
                    $unitCost = (float) $line['unit_cost'];

                    PurchasePaymentLine::create([
                        'payment_purchase_id' => $payment->id,
                        'purchase_item_id' => $line['purchase_item_id'],
                        'quantity' => $quantity,
                        'unit_cost' => $unitCost,
                        'total' => round($quantity * $unitCost, 2),
                    ]);
                }

                $newRemaining = max(0, $remainingBalance - $amountPaid);

                // The order is settled by its payment status, never by the PO
                // status — which stays as it is.
                $purchaseOrder->update([
                    'remaining_balance' => $newRemaining,
                    'payment_status' => $this->computePaymentStatus($purchaseOrder),
                ]);

                // Draw the paid amount down from the funding disbursements.
                $this->drawDownDisbursements($purchaseOrder, $amountPaid);
            });
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to record payment: '.$e->getMessage());
        }

        $purchaseOrder->refresh();
        $purchaseOrder->load([
            'supplier',
            'paymentPurchases.recordedBy',
            'paymentPurchases.lines.purchaseItem.itemDetail.item',
            'purchaseItems.itemDetail.item',
        ]);

        return $this->created('Payment recorded successfully.', $purchaseOrder);
    }

    /**
     * The order's payment status from the quantity actually paid: `paid` only
     * once every purchase item's ordered quantity is fully covered by the
     * payment lines, otherwise `ongoing`.
     */
    private function computePaymentStatus(PurchaseOrder $purchaseOrder): string
    {
        $items = $purchaseOrder->purchaseItems()->get(['id', 'quantity']);

        if ($items->isEmpty()) {
            return 'ongoing';
        }

        $paid = PurchasePaymentLine::whereIn('purchase_item_id', $items->pluck('id'))
            ->whereHas('paymentPurchase', fn ($query) => $query->where('purchase_order_id', $purchaseOrder->id))
            ->get()
            ->groupBy('purchase_item_id')
            ->map(fn ($lines) => $lines->sum(fn (PurchasePaymentLine $line) => (float) $line->quantity));

        $anyOrdered = false;

        foreach ($items as $item) {
            $ordered = (float) $item->quantity;

            if ($ordered <= 0) {
                continue;
            }

            $anyOrdered = true;

            // Only fully-paid item quantities settle the order.
            if ((float) ($paid[$item->id] ?? 0) < $ordered) {
                return 'ongoing';
            }
        }

        return $anyOrdered ? 'paid' : 'ongoing';
    }

    /**
     * The total spendable balance of the order's cash disbursements — only the
     * ones that have actually been disbursed count.
     */
    private function availableDisbursedBalance(PurchaseOrder $purchaseOrder): float
    {
        return (float) CashDisbursementRequest::where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('status', ['disbursed', 'completed'])
            ->sum('balance');
    }

    /**
     * Reduce the order's funding disbursement balances by the paid amount,
     * oldest first.
     */
    private function drawDownDisbursements(PurchaseOrder $purchaseOrder, float $amount): void
    {
        $remaining = $amount;

        $disbursements = CashDisbursementRequest::where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('status', ['disbursed', 'completed'])
            ->where('balance', '>', 0)
            ->orderBy('created_at')
            ->get();

        foreach ($disbursements as $disbursement) {
            if ($remaining <= 0) {
                break;
            }

            $applied = min((float) $disbursement->balance, $remaining);

            $disbursement->update([
                'balance' => round((float) $disbursement->balance - $applied, 2),
            ]);

            $remaining -= $applied;
        }
    }

    public function storeForBatch(RecordPurchasePaymentRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment batch ID');
        }

        $batch = PaymentBatch::with('paymentPurchases')->find($id);

        if (! $batch) {
            return $this->notFound('Payment batch not found');
        }

        if ($batch->status !== 'closed') {
            return $this->badRequest('Payments can only be recorded for closed payment batches.');
        }

        $paidSum = (float) $batch->paymentPurchases->sum('amount_paid');
        $remainingBalance = (float) $batch->remaining_balance;

        if ($remainingBalance <= 0 && (float) $batch->total > 0) {
            $remainingBalance = max(0, (float) $batch->total - $paidSum);
            $batch->update(['remaining_balance' => $remainingBalance]);
        }

        $amountPaid = (float) $data['amount_paid'];

        if ($amountPaid > $remainingBalance) {
            return $this->badRequest('Amount paid cannot exceed remaining balance.');
        }

        try {
            DB::transaction(function () use ($batch, $data, $amountPaid, $remainingBalance) {
                PaymentPurchase::create([
                    'purchase_order_id' => null,
                    'payment_cycle_id' => $batch->id,
                    'amount_paid' => $amountPaid,
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'bank_name' => $data['bank_name'] ?? null,
                    'check_number' => $data['check_number'] ?? null,
                    'check_date' => $data['check_date'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'paid_at' => $data['paid_at'],
                    'recorded_by' => Auth::user()->employee->id ?? null,
                ]);

                $newRemaining = max(0, $remainingBalance - $amountPaid);
                $fullyPaid = $newRemaining <= 0;

                $batch->update([
                    'remaining_balance' => $newRemaining,
                    'status' => $fullyPaid ? 'paid' : 'closed',
                    'paid_at' => $fullyPaid ? now() : $batch->paid_at,
                ]);

                // Once the batch is fully settled, settle every order in it too.
                if ($fullyPaid) {
                    PurchaseOrder::where('payment_cycle_id', $batch->id)
                        ->update([
                            'status' => 'paid',
                            'remaining_balance' => 0,
                        ]);
                }
            });
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to record payment: '.$e->getMessage());
        }

        $batch->refresh();
        $batch->load(['supplier', 'paymentPurchases.recordedBy']);

        return $this->created('Payment recorded successfully.', $batch);
    }
}
