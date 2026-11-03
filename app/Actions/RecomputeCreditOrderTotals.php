<?php

namespace App\Actions;

use App\Models\DeliveryItem;
use App\Models\PurchaseOrder;

/**
 * Re-price a credit order from the quantity actually received.
 *
 * Unlike pay-on-purchase (which counts inbound quantities only), credit nets
 * out returns: the billed quantity is Σ(delivery_items.quantity −
 * delivery_items.quantity_returned) across every delivery (inbound and
 * replacement). The order's subtotal becomes that quantity at the order's unit
 * price, with tax and shipping added on top; the remaining balance is the total
 * less anything already paid.
 */
class RecomputeCreditOrderTotals
{
    public function execute(PurchaseOrder $purchaseOrder): void
    {
        $purchaseOrder->loadMissing('purchaseItems');

        $subTotal = 0.0;

        foreach ($purchaseOrder->purchaseItems as $item) {
            $netDelivered = (float) DeliveryItem::query()
                ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                ->where('delivery_items.purchase_item_id', $item->id)
                ->selectRaw('COALESCE(SUM(delivery_items.quantity - delivery_items.quantity_returned), 0) as net')
                ->value('net');

            $subTotal += $netDelivered * (float) $item->unit_price;
        }

        $taxAmount = $subTotal * ((float) $purchaseOrder->tax_percentage / 100);
        $total = $subTotal + $taxAmount + (float) $purchaseOrder->shipping_charge;
        $alreadyPaid = (float) $purchaseOrder->paymentPurchases()->sum('amount_paid');

        $purchaseOrder->update([
            'sub_total' => round($subTotal, 2),
            'tax_amount' => round($taxAmount, 2),
            'total' => round($total, 2),
            'remaining_balance' => max(0, round($total - $alreadyPaid, 2)),
        ]);
    }
}
