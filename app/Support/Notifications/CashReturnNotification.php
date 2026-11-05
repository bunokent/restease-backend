<?php

namespace App\Support\Notifications;

use App\Enums\RoleName;
use App\Models\CashReturn;
use App\Models\Notification;
use App\Models\User;

/**
 * Cash return notifications.
 *
 * When the custodian issues a return the administrators are alerted so they can
 * confirm the cash was handed over; when an administrator marks it received the
 * property custodian is alerted that the return is settled.
 */
class CashReturnNotification
{
    /**
     * A cash return was issued -> alert the administrators.
     */
    public function notifyIssued(CashReturn $cashReturn): void
    {
        $recipients = User::whereHas('roles', function ($query) {
            $query->where('name', RoleName::Admin->value);
        })->get();

        foreach ($recipients as $user) {
            Notification::create([
                'user_id' => $user->id,
                'type' => 'cash_return',
                'title' => 'New Cash Return Issued',
                'message' => "Cash return {$cashReturn->return_number} for ₱"
                    .number_format((float) $cashReturn->amount, 2)
                    .' has been issued and is awaiting receipt.',
                'link' => '/admin/cash-returns',
                'is_read' => false,
            ]);
        }
    }

    /**
     * A cash return was received -> alert the property custodian.
     */
    public function notifyReceived(CashReturn $cashReturn): void
    {
        $recipients = User::whereHas('roles', function ($query) {
            $query->where('name', RoleName::PropertyCustodian->value);
        })->get();

        foreach ($recipients as $user) {
            Notification::create([
                'user_id' => $user->id,
                'type' => 'cash_return',
                'title' => 'Cash Return Received',
                'message' => "Cash return {$cashReturn->return_number} has been marked as received by the administrator.",
                'link' => '/pc/cash-returns',
                'is_read' => false,
            ]);
        }
    }
}
