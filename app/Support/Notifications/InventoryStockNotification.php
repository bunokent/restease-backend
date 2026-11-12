<?php

namespace App\Support\Notifications;

use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Http\Controllers\Inventory\CasketInventoryController;
use App\Models\Casket;
use App\Models\ItemDetail;
use App\Models\Notification;
use App\Models\User;

/**
 * Recurring low / out-of-stock alerts for the Property Custodians.
 *
 * Once a day the scheduler asks this service for the current stock picture and
 * drops one summary notification per custodian. The counts mirror the stats
 * shown on the item and casket inventory list pages, so the alert and the UI
 * never disagree.
 */
class InventoryStockNotification
{
    /**
     * Create the daily stock summary for every Property Custodian.
     *
     * @return int the number of notifications created
     */
    public function notifyDaily(): int
    {
        $itemsLow = $this->lowStockItemCount();
        $itemsOut = $this->outOfStockItemCount();
        $casketsLow = $this->lowStockCasketCount();
        $casketsOut = $this->outOfStockCasketCount();

        // Nothing to report — stay quiet instead of sending an all-clear spam.
        if (($itemsLow + $itemsOut + $casketsLow + $casketsOut) === 0) {
            return 0;
        }

        $message = "Items — low stock: {$itemsLow}, out of stock: {$itemsOut}. "
            ."Caskets — low stock: {$casketsLow}, out of stock: {$casketsOut}.";

        // Property Custodians only — never admins or any other role. This is the
        // single source of recipients for the inventory stock alert.
        $custodians = User::whereHas('roles', function ($query) {
            $query->where('name', RoleName::PropertyCustodian->value);
        })->get();

        $created = 0;

        foreach ($custodians as $custodian) {
            Notification::create([
                'user_id' => $custodian->id,
                'type' => 'inventory_stock_alert',
                'title' => 'Daily Inventory Stock Alert',
                'message' => $message,
                'link' => '/pc/inventory/items',
                'is_read' => false,
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Non-casket item details that are running low (above zero but at or below
     * their reorder point).
     */
    private function lowStockItemCount(): int
    {
        return $this->itemDetailScope()
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'item_details.rop')
            ->count();
    }

    /** Non-casket item details that have hit zero. */
    private function outOfStockItemCount(): int
    {
        return $this->itemDetailScope()->where('stock', '=', 0)->count();
    }

    /**
     * Caskets that need restocking: manufactured caskets (is_purchasable =
     * false) at or below their manufacturing point, plus purchased caskets
     * whose linked item is at or below its reorder point. Mirrors
     * {@see CasketInventoryController::index()}.
     */
    private function lowStockCasketCount(): int
    {
        $manufacturedLow = Casket::where('is_purchasable', false)
            ->whereColumn('stock', '<=', 'mfg_point')
            ->count();

        $purchasedLow = Casket::where('is_purchasable', true)
            ->whereHas('itemDetail', function ($query) {
                $query->whereColumn('stock', '<=', 'rop');
            })
            ->count();

        return $manufacturedLow + $purchasedLow;
    }

    /** Caskets whose stock has hit zero. */
    private function outOfStockCasketCount(): int
    {
        return Casket::where('stock', 0)->count();
    }

    /**
     * Base query for item details that belong to a non-casket item — casket
     * stock lives on the `caskets` table, not on `item_details`.
     */
    private function itemDetailScope()
    {
        return ItemDetail::whereHas('item', function ($query) {
            $query->where('type', '!=', ItemType::Casket->value);
        });
    }
}
