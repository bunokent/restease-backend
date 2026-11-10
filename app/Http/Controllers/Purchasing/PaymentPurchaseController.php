<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputePaymentBatchTotals;
use App\Actions\RecomputePurchaseOrderNetTotals;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordPurchaseOrderPaymentRequest;
use App\Http\Requests\Purchasing\RecordPurchasePaymentRequest;
use App\Models\CashDisbursementRequest;
use App\Models\Invoice;
use App\Models\PaymentBatch;
use App\Models\PaymentPurchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchasePaymentLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Carbon;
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
            'cashDisbursements' => fn ($query) => $query->withSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            ),
        ]);

        // Approved (and fully received) orders are payable — the amount that
        // may actually be paid is still driven by the recorded deliveries.
        $query->whereIn('status', ['approved', 'completed']);

        if ($status === 'paid') {
            $query->where('remaining_balance', '<=', 0);
        } elseif ($status === 'ongoing') {
            $query->where('remaining_balance', '>', 0)
                ->whereHas('paymentPurchases');
        } elseif ($status === 'pending') {
            $query->whereDoesntHave('paymentPurchases');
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
            $builder = PurchaseOrder::query()->whereIn('status', ['approved', 'completed']);

            if ($paymentTerms !== 'all' && ! empty($paymentTerms)) {
                $builder->where('payment_terms', $paymentTerms);
            }

            return $builder;
        };

        $stats = [
            'total' => $statsScoped()->count(),
            'pending' => $statsScoped()->whereDoesntHave('paymentPurchases')->count(),
            'ongoing' => $statsScoped()
                ->where('remaining_balance', '>', 0)
                ->whereHas('paymentPurchases')
                ->count(),
            'paid' => $statsScoped()->where('remaining_balance', '<=', 0)->count(),
            'total_remaining' => (float) $statsScoped()
                ->where('remaining_balance', '>', 0)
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

        // Pay-on-purchase is only payable once the order is completed.
        if ($purchaseOrder->status !== 'completed') {
            return $this->badRequest('Payments can only be recorded once the purchase order is completed.');
        }

        // A completed order with nothing delivered (every line closed short)
        // has no payable goods.
        if ((float) $purchaseOrder->purchaseItems->sum('number_of_deliveries') <= 0) {
            return $this->badRequest('This purchase order has no delivered items to pay for.');
        }

        $itemIds = $purchaseOrder->purchaseItems->pluck('id');

        // Latest inbound delivery — the payment date may not fall after it.
        $latestDelivery = $purchaseOrder->deliveries()
            ->where('type', 'inbound')
            ->max('delivered_at');
        $deliveryDate = $latestDelivery
            ? Carbon::parse($latestDelivery)->toDateString()
            : null;

        // Quantity already covered by recorded payment lines for this order.
        $paid = PurchasePaymentLine::whereIn('purchase_item_id', $itemIds)
            ->whereHas('paymentPurchase', fn ($query) => $query->where('purchase_order_id', $purchaseOrder->id))
            ->get()
            ->groupBy('purchase_item_id')
            ->map(fn ($lines) => $lines->sum(fn (PurchasePaymentLine $line) => (float) $line->quantity));

        $items = $purchaseOrder->purchaseItems
            ->map(function (PurchaseItem $item) use ($paid) {
                // Pay-on-purchase delivered quantity is the cumulative *inbound*
                // delivered quantity — returns do not reduce what is payable.
                $deliveredQty = (float) $item->number_of_deliveries;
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
                // The rate (not the flat amount) drives the tax on a payment,
                // which covers only the delivered quantity.
                'tax_percentage' => (float) $purchaseOrder->tax_percentage,
                'shipping_charge' => (float) $purchaseOrder->shipping_charge,
                'remaining_balance' => (float) $purchaseOrder->remaining_balance,
                'available_balance' => $this->availableDisbursedBalance($purchaseOrder),
                // The payment date may not be later than the delivery date.
                'delivery_date' => $deliveryDate,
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

        // Pay-on-purchase is only payable once the order is completed — the
        // delivered quantities (and therefore the amounts) are not final until
        // every line is closed.
        if ($purchaseOrder->status !== 'completed') {
            return $this->badRequest('Payments can only be recorded once the purchase order is completed.');
        }

        // A completed order with nothing delivered (every line closed short)
        // has no payable goods.
        if ((float) $purchaseOrder->purchaseItems->sum('number_of_deliveries') <= 0) {
            return $this->badRequest('This purchase order has no delivered items to pay for.');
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

            // Pay-on-purchase delivered quantity — cumulative inbound only,
            // returns are never subtracted here.
            $delivered = (float) ($ownedItems->get($purchaseItemId)?->number_of_deliveries ?? 0);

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
        // Tax is derived from what is actually being paid for, not the order's
        // flat amount: the delivered quantity may fall short of the ordered
        // quantity (out of stock), so charging the full PO tax would overcharge.
        // The order's tax *rate* still applies to the paid subtotal.
        $taxAmount = round($subtotal * ((float) $purchaseOrder->tax_percentage / 100), 2);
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

                // Only the balance moves — the PO status stays as it is, and
                // settlement is derived from the money recorded.
                $purchaseOrder->update([
                    'remaining_balance' => $newRemaining,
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

        if ($batch->status === 'paid') {
            return $this->badRequest('This payment batch is already fully paid.');
        }

        // The billing terms must be agreed before any money is recorded, since
        // the outstanding balance is what late interest is charged against.
        if (! $batch->interest_start_date || $batch->late_rate_percent === null) {
            return $this->badRequest(
                'Set the batch interest start date and late interest rate before recording a payment.'
            );
        }

        // The payment settles the period, so it cannot predate the period's
        // last day.
        if ($data['paid_at'] < $batch->end_date->toDateString()) {
            return $this->unprocessableEntity([
                'errors' => [
                    'paid_at' => ['The payment date cannot be earlier than the batch period end date.'],
                ],
            ]);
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

        // The receipt backing the payment is mandatory.
        $receiptPath = null;
        $receiptUrl = null;

        if ($request->hasFile('receipt_file')) {
            $receiptPath = $request->file('receipt_file')->store('purchase_payment_receipts', 'public');
            $receiptUrl = Storage::disk('public')->url($receiptPath);
        }

        try {
            DB::transaction(function () use ($batch, $data, $amountPaid, $receiptPath, $receiptUrl) {
                PaymentPurchase::create([
                    'purchase_order_id' => null,
                    'payment_batch_id' => $batch->id,
                    'amount_paid' => $amountPaid,
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'receipt_number' => $data['receipt_number'],
                    'receipt_file' => $receiptPath,
                    'receipt_url' => $receiptUrl,
                    'bank_name' => $data['bank_name'] ?? null,
                    'check_number' => $data['check_number'] ?? null,
                    'check_date' => $data['check_date'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'paid_at' => $data['paid_at'],
                    'recorded_by' => Auth::user()->employee->id ?? null,
                ]);

                // A batch payment is spread across the invoices it groups,
                // oldest first, settling each one as it is fully covered.
                $this->applyPaymentToInvoices($batch, $amountPaid);

                app(RecomputePaymentBatchTotals::class)->execute($batch);
            });
        } catch (Throwable $e) {
            if ($receiptPath) {
                Storage::disk('public')->delete($receiptPath);
            }

            return $this->internalServerError('Failed to record payment: '.$e->getMessage());
        }

        $batch->refresh();
        $batch->load([
            'supplier',
            'invoices.delivery.purchaseOrder',
            // Lets each invoice derive its "batched"/"payment_in_progress" status.
            'invoices.paymentBatch',
            'paymentPurchases.recordedBy',
        ]);

        return $this->created('Payment recorded successfully.', $batch);
    }

    /**
     * Distribute a recorded batch payment across the batch's invoices, oldest
     * first, keeping each invoice's balance, status and paid date in step, then
     * refresh the affected purchase orders' net_15 totals.
     */
    private function applyPaymentToInvoices(PaymentBatch $batch, float $amount): void
    {
        $remaining = $amount;

        // Accrued late interest is settled first, then whatever is left flows
        // FIFO across the batch's invoices (oldest first).
        $interest = (float) $batch->late_interest_amount;

        if ($interest > 0 && $remaining > 0) {
            $appliedToInterest = min($interest, $remaining);
            $batch->update(['late_interest_amount' => round($interest - $appliedToInterest, 2)]);
            $remaining = round($remaining - $appliedToInterest, 2);
        }

        $invoices = Invoice::where('payment_batch_id', $batch->id)
            ->where('remaining_balance', '>', 0)
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();

        $affectedOrders = collect();

        foreach ($invoices as $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $applied = min((float) $invoice->remaining_balance, $remaining);
            $newBalance = round((float) $invoice->remaining_balance - $applied, 2);

            $invoice->update([
                'remaining_balance' => max(0, $newBalance),
                'payment_status' => $newBalance <= 0 ? 'paid' : 'ongoing',
                'paid_at' => $newBalance <= 0 ? now() : null,
            ]);

            $affectedOrders->push($invoice->purchase_order_id);
            $remaining -= $applied;
        }

        // Keep the parent purchase orders' billed totals in step.
        $recompute = app(RecomputePurchaseOrderNetTotals::class);

        PurchaseOrder::whereIn('id', $affectedOrders->filter()->unique()->values())
            ->get()
            ->each(fn (PurchaseOrder $order) => $recompute->execute($order));
    }
}
