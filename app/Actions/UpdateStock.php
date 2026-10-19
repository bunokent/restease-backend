<?php

namespace App\Actions;

use App\Enums\CasketInventoryLogType;
use App\Models\Delivery;
use App\Models\FuneralCase;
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
        ?FuneralCase $funeralCase = null,
        ?string $note = null,
        ?CasketInventoryLogType $casketLogType = null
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
                $funeralCase,
                $note,
                $casketLogType
            ) {
                $itemDetail->increment('stock', $stockChange);

                $itemDetail->itemInventoryLogs()->create([
                    'delivery_id' => $delivery?->id,
                    'request_id' => $request?->id,
                    'purchase_order_id' => $purchaseOrder?->id,
                    'return_slip_id' => $returnSlip?->id,
                    'funeral_case_id' => $funeralCase?->id,
                    'item_detail_id' => $itemDetail->id,
                    'type' => $logType,
                    'quantity_change' => $stockChange,
                    'note' => $note,
                ]);

                // A casket-type item and its casket are the same physical
                // stock, so mirror the change onto the linked casket whenever
                // the caller declares a casket log type.
                if ($casketLogType !== null && $itemDetail->casket) {
                    app(UpdateCasketStock::class)->execute(
                        casket: $itemDetail->casket,
                        stockChange: $stockChange,
                        logType: $casketLogType,
                        delivery: $delivery,
                        returnSlip: $returnSlip,
                        note: $note,
                    );
                }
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
