<?php

namespace App\Support\Notifications;

use App\Actions\AccrueBatchMonthlyInterest;
use App\Enums\RoleName;
use App\Models\Notification;
use App\Models\PaymentBatch;
use App\Models\User;

/**
 * Payment batch notification rules.
 *
 * Late interest applied to an overdue batch is surfaced to the administrator
 * and the property custodian who settle it. Triggered by
 * {@see AccrueBatchMonthlyInterest} both when the monthly job runs
 * and when a batch is created with an interest start date already in the past.
 */
class PaymentBatchNotification
{
    /**
     * Late interest was applied to a batch — alert the reviewers.
     */
    public function notifyInterestApplied(PaymentBatch $batch, float $amount, int $months): void
    {
        $recipients = User::whereHas('roles', function ($query) {
            $query->whereIn('name', [
                RoleName::Admin->value,
                RoleName::PropertyCustodian->value,
            ]);
        })->get();

        foreach ($recipients as $user) {
            $segment = strtolower((string) $user->active_role) === RoleName::PropertyCustodian->value
                ? 'pc'
                : 'admin';

            Notification::create([
                'user_id' => $user->id,
                'type' => 'late_interest',
                'title' => 'Payment batch overdue — late interest applied',
                'message' => "Batch {$batch->code} is past its interest start date; ₱"
                    .number_format($amount, 2)
                    ." late interest was charged for {$months} month(s) on its outstanding balance.",
                'link' => "/{$segment}/purchase-payments/payment-batches/{$batch->id}",
                'is_read' => false,
            ]);
        }
    }
}
