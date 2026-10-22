<?php

namespace App\Actions;

use App\Enums\CasketInventoryLogType;
use App\Models\Casket;
use App\Models\Delivery;
use App\Models\ManufacturedCasket;
use App\Models\ReturnSlip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateCasketStock
{
    public function execute(
        Casket $casket,
        float $stockChange,
        CasketInventoryLogType $logType,
        ?Delivery $delivery = null,
        ?ReturnSlip $returnSlip = null,
        ?ManufacturedCasket $manufacturedCasket = null,
        ?string $note = null
    ): void {
        try {
            DB::transaction(function () use (
                $casket,
                $stockChange,
                $logType,
                $delivery,
                $returnSlip,
                $manufacturedCasket,
                $note
            ) {
                $casket->increment('stock', $stockChange);

                $casket->casketInventoryLogs()->create([
                    'delivery_id' => $delivery?->id,
                    'return_slip_id' => $returnSlip?->id,
                    'manufactured_casket_id' => $manufacturedCasket?->id,
                    'casket_id' => $casket->id,
                    'type' => $logType->value,
                    'quantity_change' => $stockChange,
                    'note' => $note,
                ]);
            });
        } catch (Throwable $throwable) {
            Log::error('Failed to update casket stock', [
                'casket_id' => $casket->id,
                'stock_change' => $stockChange,
                'direction' => $logType->value,
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
            ]);

            throw $throwable;
        }
    }
}
