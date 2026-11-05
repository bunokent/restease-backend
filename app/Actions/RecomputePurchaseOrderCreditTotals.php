<?php

namespace App\Actions;

use App\Models\PurchaseOrder;

/**
 * For a credit purchase order, the billed amounts come from the invoices raised
 * against its deliveries. Roll the order's totals up from those invoices.
 *
 * The order is left untouched while it has no invoices yet, so its original
 * ordered totals still show until the first invoice is recorded.
 */
class RecomputePurchaseOrderCreditTotals
{
    public function execute(PurchaseOrder $purchaseOrder): void
    {
        $invoices = $purchaseOrder->invoices()->get([
            'sub_total', 'tax_amount', 'shipping_cost', 'total', 'remaining_balance',
        ]);

        if ($invoices->isEmpty()) {
            return;
        }

        $purchaseOrder->update([
            'sub_total' => round((float) $invoices->sum('sub_total'), 2),
            'tax_amount' => round((float) $invoices->sum('tax_amount'), 2),
            'shipping_charge' => round((float) $invoices->sum('shipping_cost'), 2),
            'total' => round((float) $invoices->sum('total'), 2),
            'remaining_balance' => round((float) $invoices->sum('remaining_balance'), 2),
        ]);
    }
}
