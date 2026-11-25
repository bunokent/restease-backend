<?php

namespace App\Console\Commands;

use App\Support\Notifications\WakeItemOverdueNotification;
use Illuminate\Console\Command;

/**
 * Daily check for wake equipment still held by a funeral case past the
 * configurable day limit. The detection/notification logic lives in
 * {@see WakeItemOverdueNotification}; this command just triggers it.
 */
class CheckOverdueWakeItems extends Command
{
    protected $signature = 'wake-items:check-overdue';

    protected $description = 'Alert admins and property custodians about wake items not returned within the configured day limit';

    public function handle(WakeItemOverdueNotification $notification): int
    {
        $maxDays = WakeItemOverdueNotification::maxDays();
        $flagged = $notification->notifyOverdue();

        if ($flagged === 0) {
            $this->info("No overdue wake items found (limit: {$maxDays} days).");

            return self::SUCCESS;
        }

        $this->info("Flagged {$flagged} overdue wake item(s) (limit: {$maxDays} days).");

        return self::SUCCESS;
    }
}
