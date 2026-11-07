<?php

namespace App\Actions;

use App\Models\PaymentBatch;
use App\Support\Notifications\PaymentBatchNotification;
use Carbon\Carbon;

/**
 * Apply every monthly late-interest charge that has come due on a batch up to
 * (and including) the given date.
 *
 * Interest is charged once a month — the first charge lands on the batch's
 * `interest_start_date`, then on the same day-of-month thereafter (clamped to
 * the last day when a month is shorter, e.g. the 31st in February). The batch's
 * `late_interest_date` cursor records the last month already charged, so
 * repeated runs are idempotent.
 */
class AccrueBatchMonthlyInterest
{
    /**
     * @return array{months: int, amount: float} the charges applied by this call
     */
    public function execute(PaymentBatch $batch, Carbon $asOf): array
    {
        $nothing = ['months' => 0, 'amount' => 0.0];

        if (! $batch->interest_start_date || $batch->late_rate_percent === null) {
            return $nothing;
        }

        $rate = (float) $batch->late_rate_percent;

        if ($rate <= 0) {
            return $nothing;
        }

        $asOf = $asOf->copy()->startOfDay();
        $anchor = Carbon::parse($batch->interest_start_date)->startOfDay();

        // Interest has not started yet.
        if ($asOf->lt($anchor)) {
            return $nothing;
        }

        // The balance interest is charged on: the invoices' outstanding amounts
        // plus any interest already accrued on the batch.
        $invoiceBalance = round((float) $batch->invoices()->sum('remaining_balance'), 2);

        if ($invoiceBalance <= 0 && (float) $batch->late_interest_amount <= 0) {
            return $nothing;
        }

        $interestAccrued = (float) $batch->late_interest_amount;
        $charged = 0.0;
        $months = 0;
        $cursor = $batch->late_interest_date
            ? Carbon::parse($batch->late_interest_date)->startOfDay()
            : null;

        // The next charge is the interest start date the first time, then the
        // same day-of-month a month later.
        $next = $cursor
            ? $this->advanceMonthly($cursor, $anchor->day)
            : $anchor->copy();

        while ($next->lte($asOf)) {
            $balance = $invoiceBalance + $interestAccrued;
            $interest = round($balance * $rate / 100, 2);

            if ($interest <= 0) {
                break;
            }

            $interestAccrued = round($interestAccrued + $interest, 2);
            $charged = round($charged + $interest, 2);
            $cursor = $next->copy();
            $next = $this->advanceMonthly($next, $anchor->day);
            $months++;
        }

        if ($months === 0) {
            return $nothing;
        }

        // Only the first overdue month is announced, so the inbox is not
        // flooded every month the batch stays unpaid.
        $firstApplication = $batch->late_interest_applied_at === null;

        $batch->update([
            'late_interest_amount' => $interestAccrued,
            'late_interest_date' => $cursor->toDateString(),
            'late_interest_applied_at' => $batch->late_interest_applied_at ?? now(),
        ]);

        // Recompute the roll-up so the batch's remaining balance and status
        // include the freshly accrued interest.
        app(RecomputePaymentBatchTotals::class)->execute($batch);

        if ($firstApplication) {
            app(PaymentBatchNotification::class)->notifyInterestApplied($batch, $charged, $months);
        }

        return ['months' => $months, 'amount' => $charged];
    }

    /**
     * The next monthly anniversary of the interest start date, re-anchored to
     * its day-of-month (clamped to a shorter month) so it never drifts.
     */
    private function advanceMonthly(Carbon $date, int $anchorDay): Carbon
    {
        $firstOfNextMonth = $date->copy()->startOfMonth()->addMonth();
        $day = min($anchorDay, $firstOfNextMonth->daysInMonth);

        return $firstOfNextMonth->setDay($day)->startOfDay();
    }
}
