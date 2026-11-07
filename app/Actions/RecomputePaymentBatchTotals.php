<?php

namespace App\Actions;

use App\Models\PaymentBatch;

/**
 * Roll a payment batch's totals up from the invoices grouped into it, and move
 * its status through the settlement lifecycle: pending -> partially_paid ->
 * paid.
 */
class RecomputePaymentBatchTotals
{
    public function execute(PaymentBatch $batch): void
    {
        $invoices = $batch->invoices()->get(['total', 'remaining_balance']);

        $total = round((float) $invoices->sum('total'), 2);
        // Accrued late interest is part of what the batch owes.
        $interest = round((float) $batch->late_interest_amount, 2);
        $owed = round($total + $interest, 2);
        $remaining = round((float) $invoices->sum('remaining_balance') + $interest, 2);
        $paid = round($owed - $remaining, 2);

        $attributes = [
            'total' => $total,
            'remaining_balance' => max(0, $remaining),
        ];

        if ($owed > 0 && $remaining <= 0) {
            // Fully settled.
            $attributes['status'] = 'paid';
            $attributes['paid_at'] = $batch->paid_at ?? now();
        } elseif ($paid > 0) {
            // Something has been paid but a balance remains.
            $attributes['status'] = 'partially_paid';
            $attributes['paid_at'] = null;
        } else {
            // Nothing paid yet.
            $attributes['status'] = 'pending';
            $attributes['paid_at'] = null;
        }

        $batch->update($attributes);
    }
}
