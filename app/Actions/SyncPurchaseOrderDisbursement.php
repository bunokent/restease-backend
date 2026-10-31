<?php

namespace App\Actions;

use App\Models\CashDisbursementRequest;
use App\Models\CashRequestUpdate;
use App\Models\Employee;
use App\Models\PurchaseOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Keep the cash disbursement raised for a purchase order in step with the
 * order's approval decision.
 *
 * Only a still-`pending` disbursement is moved, so a decision an admin has
 * already made on the disbursement itself is never clobbered.
 */
class SyncPurchaseOrderDisbursement
{
    /** The order was approved -> approve its pending disbursement. */
    public function approve(PurchaseOrder $purchaseOrder): void
    {
        $this->withPending($purchaseOrder, function (CashDisbursementRequest $disbursement, ?Employee $actor) use ($purchaseOrder) {
            $disbursement->update([
                'status' => 'awaiting_disbursement',
                'reviewed_by' => $actor?->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
                'return_reason' => null,
                'returned_at' => null,
            ]);

            $this->record(
                $disbursement,
                'approved',
                $actor,
                note: "Approved with purchase order {$purchaseOrder->po_number}."
            );
        });
    }

    /** The order was declined -> reject its pending disbursement. */
    public function decline(PurchaseOrder $purchaseOrder, ?string $reason = null): void
    {
        $this->withPending($purchaseOrder, function (CashDisbursementRequest $disbursement, ?Employee $actor) use ($reason) {
            $disbursement->update([
                'status' => 'rejected',
                'reviewed_by' => $actor?->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->record($disbursement, 'rejected', $actor, note: $reason);
        });
    }

    /**
     * The order was edited during review -> keep a still-pending
     * disbursement's amount and required date in step with the order.
     */
    public function syncAmount(PurchaseOrder $purchaseOrder): void
    {
        $this->withPending($purchaseOrder, function (CashDisbursementRequest $disbursement, ?Employee $actor) use ($purchaseOrder) {
            $total = round((float) $purchaseOrder->total, 2);
            $total = $total > 0 ? $total : round((float) $disbursement->requested_amount, 2);

            $neededAt = $purchaseOrder->needed_at;
            $requiredDate = $neededAt
                ? Carbon::parse($neededAt)->max(Carbon::today())
                : Carbon::parse($disbursement->required_disbursement_date);

            $changes = [];

            if ((float) $disbursement->requested_amount !== $total) {
                $changes[] = [
                    'field' => 'requested_amount',
                    'label' => 'Amount requested',
                    'from' => '₱'.number_format((float) $disbursement->requested_amount, 2),
                    'to' => '₱'.number_format($total, 2),
                ];
            }

            $fromDate = optional($disbursement->required_disbursement_date)->format('M j, Y');
            $toDate = $requiredDate->format('M j, Y');

            if ($fromDate !== $toDate) {
                $changes[] = [
                    'field' => 'required_disbursement_date',
                    'label' => 'Required date',
                    'from' => $fromDate,
                    'to' => $toDate,
                ];
            }

            if ($changes === []) {
                return;
            }

            $disbursement->update([
                'requested_amount' => $total,
                'required_disbursement_date' => $requiredDate->toDateString(),
            ]);

            $this->record($disbursement, 'updated', $actor, $changes);
        });
    }

    /**
     * Run the callback against each of the order's disbursements, but only
     * while they are still pending — a decision an admin already made on a
     * request is never clobbered.
     *
     * @param  callable(CashDisbursementRequest, ?Employee): void  $callback
     */
    private function withPending(PurchaseOrder $purchaseOrder, callable $callback): void
    {
        $actor = Auth::user()?->employee;

        $purchaseOrder->cashDisbursements()
            ->where('status', 'pending')
            ->get()
            ->each(fn (CashDisbursementRequest $disbursement) => $callback($disbursement, $actor));
    }

    /**
     * @param  array<int, array{field: string, label: string, from: ?string, to: ?string}>  $changes
     */
    private function record(
        CashDisbursementRequest $disbursement,
        string $action,
        ?Employee $actor,
        array $changes = [],
        ?string $note = null
    ): void {
        CashRequestUpdate::create([
            'requestable_type' => $disbursement->getMorphClass(),
            'requestable_id' => $disbursement->id,
            'edited_by' => $actor?->id,
            'action' => $action,
            'status' => $disbursement->status,
            'changes' => $changes,
            'note' => $note,
        ]);
    }
}
