<?php

namespace App\Console\Commands;

use App\Actions\RecomputePaymentBatchTotals;
use App\Enums\RoleName;
use App\Models\Notification;
use App\Models\PaymentBatch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Charge daily late interest on overdue payment batches.
 *
 * Interest begins the day after a batch's due date and is charged on the
 * batch's outstanding balance only — never on the full invoiced total. The
 * batch's `late_interest_date` cursor records the last day already charged, so
 * the command can run daily (and catch up on missed days) without double
 * charging.
 */
class AccrueLateInterest extends Command
{
    protected $signature = 'batches:accrue-late-interest {--date= : Accrue up to this date (Y-m-d); defaults to today}';

    protected $description = 'Apply daily late interest to overdue payment batches';

    public function handle(): int
    {
        $today = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : Carbon::today();

        $batches = PaymentBatch::with('supplier')
            ->whereNotNull('due_date')
            ->whereNotNull('late_rate_percent')
            ->where('late_rate_percent', '>', 0)
            ->where('status', '!=', 'paid')
            ->get();

        $charged = 0;
        $notified = 0;

        foreach ($batches as $batch) {
            $due = Carbon::parse($batch->due_date)->startOfDay();

            // Start from the day after the due date; resume from the stored
            // cursor when the job has already run before.
            $cursor = $batch->late_interest_date
                ? Carbon::parse($batch->late_interest_date)->startOfDay()
                : $due;

            if ($cursor->lt($due)) {
                $cursor = $due;
            }

            if (! $cursor->lt($today)) {
                continue;
            }

            // The balance interest is charged on: the invoices' outstanding
            // amounts plus any interest already accrued on the batch.
            $invoiceBalance = round((float) $batch->invoices()->sum('remaining_balance'), 2);

            if ($invoiceBalance <= 0 && (float) $batch->late_interest_amount <= 0) {
                continue;
            }

            $rate = (float) $batch->late_rate_percent;
            $interestAccrued = (float) $batch->late_interest_amount;
            $chargedToday = 0.0;
            $days = 0;

            while ($cursor->lt($today)) {
                $cursor->addDay();

                $balance = $invoiceBalance + $interestAccrued;
                $interest = round($balance * $rate / 100, 2);

                if ($interest <= 0) {
                    break;
                }

                $interestAccrued = round($interestAccrued + $interest, 2);
                $chargedToday = round($chargedToday + $interest, 2);
                $days++;
            }

            if ($chargedToday <= 0) {
                continue;
            }

            $firstApplication = $batch->late_interest_applied_at === null;

            $batch->update([
                'late_interest_amount' => $interestAccrued,
                'late_interest_date' => $cursor->toDateString(),
                'late_interest_applied_at' => $batch->late_interest_applied_at ?? now(),
            ]);

            // Recompute the roll-up so the batch's remaining balance includes
            // the freshly accrued interest.
            app(RecomputePaymentBatchTotals::class)->execute($batch);

            $charged++;

            // Only the first overdue day is announced, so the inbox is not
            // flooded every single day the batch stays unpaid.
            if ($firstApplication && $this->notifyReviewers($batch, $chargedToday, $days)) {
                $notified++;
            }
        }

        $this->info("Late interest accrued for {$charged} batch(es); {$notified} overdue notice(s) sent.");

        return self::SUCCESS;
    }

    /**
     * Alert the admins and the property custodian that a batch is overdue.
     */
    private function notifyReviewers(PaymentBatch $batch, float $amount, int $days): bool
    {
        $recipients = User::whereHas('roles', function ($query) {
            $query->whereIn('name', [
                RoleName::Admin->value,
                RoleName::PropertyCustodian->value,
            ]);
        })->get();

        if ($recipients->isEmpty()) {
            return false;
        }

        foreach ($recipients as $user) {
            $segment = strtolower((string) $user->active_role) === RoleName::PropertyCustodian->value
                ? 'pc'
                : 'admin';

            Notification::create([
                'user_id' => $user->id,
                'type' => 'late_interest',
                'title' => 'Payment batch overdue — late interest applied',
                'message' => "Batch {$batch->code} is past its due date; ₱".number_format($amount, 2)
                    ." late interest was charged for {$days} day(s) on its outstanding balance.",
                'link' => "/{$segment}/purchase-payments/payment-batches/{$batch->id}",
                'is_read' => false,
            ]);
        }

        return true;
    }
}
