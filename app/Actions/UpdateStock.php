<?php

namespace App\Actions;

use App\Models\Delivery;
use App\Models\ItemDetail;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\ReturnSlip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateStock
{
    public function execute(
        ItemDetail $itemDetail,
        float $stockChange,
        string $logType,
        ?Delivery $delivery = null,
        ?Request $request = null,
        ?PurchaseOrder $purchaseOrder = null,
        ?ReturnSlip $returnSlip = null,
        ?string $note = null
    ): void {
        try {
            DB::transaction(function () use (
                $itemDetail,
                $stockChange,
                $purchaseOrder,
                $logType,
                $request,
                $delivery,
                $returnSlip,
                $note
            ) {
                $itemDetail->increment('stock', $stockChange);

                $itemDetail->itemInventoryLogs()->create([
                    'delivery_id' => $delivery?->id,
                    'request_id' => $request?->id,
                    'purchase_order_id' => $purchaseOrder?->id,
                    'return_slip_id' => $returnSlip?->id,
                    'item_detail_id' => $itemDetail->id,
                    'type' => $logType,
                    'quantity_change' => $stockChange,
                    'note' => $note,
                ]);
            });
        } catch (Throwable $throwable) {
            Log::error('Failed to update stock', [
                'item_detail_id' => $itemDetail->id,
                'stock_change' => $stockChange,
                'direction' => $logType,
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
            ]);

            throw $throwable;
        }
    }
}
