<?php

namespace App\Console\Commands;

use App\Support\Notifications\InventoryStockNotification;
use Illuminate\Console\Command;

/**
 * Emails the Property Custodians a daily low / out-of-stock summary for items
 * and caskets. The counting logic lives in
 * {@see InventoryStockNotification}; this command just triggers it.
 */
class NotifyStockLevels extends Command
{
    protected $signature = 'inventory:stock-alert';

    protected $description = 'Send a daily low / out-of-stock summary to Property Custodians';

    public function handle(InventoryStockNotification $notification): int
    {
        $created = $notification->notifyDaily();

        if ($created === 0) {
            $this->info('Inventory is healthy — no stock alert sent.');

            return self::SUCCESS;
        }

        $this->info("Stock alert sent to {$created} property custodian(s).");

        return self::SUCCESS;
    }
}
