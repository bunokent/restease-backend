<?php

namespace App\Actions;

use App\Models\CashDisbursementRequest;
use App\Models\CashRequestUpdate;
use App\Models\Employee;
use App\Models\PurchaseOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Raise the cash disbursement(s) that pay for a purchase order.
 *
 * Pay-on-purchase orders that are submitted for approval (status `pending`)
 * get one linked request automatically; the order's approval decision drives
 * it from there (see {@see SyncPurchaseOrderDisbursement}).
 *
 * Once an order is approved the property custodian may raise additional
 * requests by hand ({@see createAdditional()}) — the fallback for a price
 * mismatch where the approved amount no longer covers the actual cost.
 */
class CreatePurchaseOrderDisbursement
{
    /**
     * The automatic request for a freshly submitted pay-on-purchase order.
     */
    public function execute(PurchaseOrder $purchaseOrder): ?CashDisbursementRequest
    {
        // Only orders submitted for approval raise a disbursement.
        if (($purchaseOrder->status ?? 'pending') !== 'pending') {
            return null;
        }

        // Net 15 purchases are settled through payment batches, not cash.
        if (($purchaseOrder->payment_terms ?? null) !== 'on_purchase') {
            return null;
        }

        // Never raise more than one automatic disbursement per order.
        if ($purchaseOrder->cashDisbursements()->exists()) {
            return null;
        }

        return $this->buildAutomatic($purchaseOrder);
    }

    /**
     * Raise the disbursement for an existing order whose payment terms were
     * switched to pay-on-purchase during admin review.
     *
     * Unlike {@see execute()} this is not limited to pending orders and ignores
     * a previously declined request, so flipping Net 15 -> pay-on-purchase
     * always leaves the order with a payable request.
     */
    public function createForReview(PurchaseOrder $purchaseOrder): ?CashDisbursementRequest
    {
        if (($purchaseOrder->payment_terms ?? null) !== 'on_purchase') {
            return null;
        }

        // An active request already exists — leave it untouched. Only a missing
        // or previously declined request is (re)raised.
        if ($purchaseOrder->cashDisbursements()->where('status', '!=', 'rejected')->exists()) {
            return null;
        }

        return $this->buildAutomatic($purchaseOrder);
    }

    /**
     * Build the standard pay-on-purchase request, attributed to the property
     * custodian who prepared the order.
     */
    private function buildAutomatic(PurchaseOrder $purchaseOrder): ?CashDisbursementRequest
    {
        $employee = $purchaseOrder->preparedBy
            ?? Employee::find($purchaseOrder->prepared_by);

        if (! $employee) {
            return null;
        }

        $total = round((float) $purchaseOrder->total, 2);

        // A zero-value order has nothing to release.
        if ($total <= 0) {
            return null;
        }

        // The disbursement must be dated today or later — an overdue order
        // falls back to today rather than failing the whole creation.
        $requiredDate = $purchaseOrder->needed_at
            ? Carbon::parse($purchaseOrder->needed_at)->max(Carbon::today())
            : Carbon::today();

        return $this->store($purchaseOrder, $employee, [
            'purpose' => "Payment for purchase order {$purchaseOrder->po_number}",
            'expense_category' => 'Purchase Order',
            'requested_amount' => $total,
            'required_disbursement_date' => $requiredDate,
            // Cash disbursements are always paid in cash.
            'payment_method' => 'cash',
            'remarks' => "Auto-generated from purchase order {$purchaseOrder->po_number}.",
        ]);
    }

    /**
     * A hand-raised request on an approved order — the fallback for a price
     * mismatch. Attributed to the signed-in user, who owns it like any other
     * cash disbursement request.
     *
     * @param  array{purpose: string, requested_amount: float, required_disbursement_date: string, remarks?: ?string}  $data
     */
    public function createAdditional(
        PurchaseOrder $purchaseOrder,
        array $data,
        ?string $documentPath = null,
        ?string $documentUrl = null
    ): CashDisbursementRequest {
        $employee = Auth::user()?->employee
            ?? $purchaseOrder->preparedBy
            ?? Employee::find($purchaseOrder->prepared_by);

        return $this->store($purchaseOrder, $employee, [
            'purpose' => $data['purpose'],
            'expense_category' => 'Purchase Order',
            'requested_amount' => round((float) $data['requested_amount'], 2),
            'required_disbursement_date' => Carbon::parse($data['required_disbursement_date']),
            // Cash disbursements are always paid in cash.
            'payment_method' => 'cash',
            'supporting_document_path' => $documentPath,
            'supporting_document_url' => $documentUrl,
            'remarks' => $data['remarks'] ?? null,
        ]);
    }

    /**
     * @param  array{purpose: string, expense_category: string, requested_amount: float, required_disbursement_date: Carbon, supporting_document_path?: ?string, supporting_document_url?: ?string, remarks: ?string}  $attributes
     */
    private function store(PurchaseOrder $purchaseOrder, Employee $employee, array $attributes): CashDisbursementRequest
    {
        $requiredDate = $attributes['required_disbursement_date'];

        $disbursement = CashDisbursementRequest::create([
            'request_number' => $this->generateNumber(),
            'employee_id' => $employee->id,
            'purchase_order_id' => $purchaseOrder->id,
            'purpose' => $attributes['purpose'],
            'expense_category' => $attributes['expense_category'],
            'requested_amount' => $attributes['requested_amount'],
            // No spendable balance until the funds are actually disbursed.
            'balance' => 0,
            'required_disbursement_date' => $requiredDate->toDateString(),
            // Cash disbursements are always paid in cash.
            'payment_method' => 'cash',
            'supporting_document_path' => $attributes['supporting_document_path'] ?? null,
            'supporting_document_url' => $attributes['supporting_document_url'] ?? null,
            'status' => 'pending',
            'remarks' => $attributes['remarks'],
        ]);

        // Opening entry of the history trail.
        CashRequestUpdate::create([
            'requestable_type' => $disbursement->getMorphClass(),
            'requestable_id' => $disbursement->id,
            'edited_by' => $employee->id,
            'action' => 'created',
            'status' => $disbursement->status,
            'changes' => [
                ['field' => 'purpose', 'label' => 'Purpose', 'from' => null, 'to' => $disbursement->purpose],
                ['field' => 'expense_category', 'label' => 'Category', 'from' => null, 'to' => $disbursement->expense_category],
                ['field' => 'requested_amount', 'label' => 'Amount requested', 'from' => null, 'to' => '₱'.number_format((float) $disbursement->requested_amount, 2)],
                ['field' => 'required_disbursement_date', 'label' => 'Required date', 'from' => null, 'to' => $requiredDate->format('M j, Y')],
                ['field' => 'payment_method', 'label' => 'Payment method', 'from' => null, 'to' => $this->paymentMethodLabel($disbursement->payment_method)],
                ['field' => 'remarks', 'label' => 'Remarks', 'from' => null, 'to' => $disbursement->remarks],
            ],
            'note' => $attributes['remarks'],
        ]);

        return $disbursement;
    }

    private function generateNumber(): string
    {
        do {
            $number = 'CDR-'.Str::upper(Str::random(8));
        } while (CashDisbursementRequest::where('request_number', $number)->exists());

        return $number;
    }

    private function paymentMethodLabel(string $value): string
    {
        return match ($value) {
            'cash' => 'Cash',
            'cheque' => 'Cheque',
            'bank_transfer' => 'Bank Transfer',
            'online' => 'Online Payment',
            default => $value,
        };
    }
}
