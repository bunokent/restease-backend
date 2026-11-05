<?php

namespace App\Actions;

use App\Models\PaymentBatch;

/**
 * Roll a payment batch's totals up from the invoices grouped into it, and
 * settle the batch automatically once its remaining balance reaches zero.
 */
class RecomputePaymentBatchTotals
{
    public function execute(PaymentBatch $batch): void
    {
        $invoices = $batch->invoices()->get(['total', 'remaining_balance']);

        $total = round((float) $invoices->sum('total'), 2);
        // Accrued late interest is part of what the batch still owes.
        $interest = round((float) $batch->late_interest_amount, 2);
        $remaining = round((float) $invoices->sum('remaining_balance') + $interest, 2);

        $attributes = [
            'total' => $total,
            'remaining_balance' => max(0, $remaining),
        ];

        // A batch settles itself the moment its invoices and interest are paid.
        if (($total > 0 || $interest > 0) && $remaining <= 0) {
            $attributes['status'] = 'paid';
            $attributes['paid_at'] = $batch->paid_at ?? now();
        } elseif ($batch->status === 'paid' && $remaining > 0) {
            $attributes['status'] = 'closed';
            $attributes['paid_at'] = null;
        }

        $batch->update($attributes);
    }
}
