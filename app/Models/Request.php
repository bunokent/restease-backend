<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'employee_id',
    'request_number',
    'emp_role',
    'status',
])]
#[WithoutTimestamps]
class Request extends Model
{
    use HasUuids;

    public const ACTIVE_TRANSPORT_STATUSES = [
        'pending',
        'assigned',
        'picked_up',
        'in_transit',
        //        'delivered',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function itemInventoryLog(): HasOne
    {
        return $this->hasOne(ItemInventoryLog::class);
    }

    public function isDispatchable(): bool
    {
        return $this->stockCheck()['dispatchable'];
    }

    public function stockCheck(): array
    {
        // 1. Status gate
        if ($this->status !== 'approved' && $this->status !== 'pending') {
            return [
                'dispatchable' => false,
                'reason' => match ($this->status) {
                    //                    'pending' => 'Request is still pending approval.',
                    'declined' => 'Request was declined.',
                    'cancelled' => 'Request was cancelled.',
                    'completed' => 'Request already completed.',
                    default => 'Request is not ready for dispatch.',
                },
                'items' => [],
            ];
        }
        // 2. No active transport
        if ($this->relationLoaded('transports')) {
            $hasActiveTransport = $this->transports
                ->whereIn('status', self::ACTIVE_TRANSPORT_STATUSES)
                ->isNotEmpty();
        } else {
            $hasActiveTransport = $this->transports()
                ->whereIn('status', self::ACTIVE_TRANSPORT_STATUSES)
                ->exists();
        }

        if ($hasActiveTransport) {
            return [
                'dispatchable' => false,
                'reason' => 'This request already has an active delivery in progress.',
                'items' => [],
            ];
        }

        // 3. Load items
        if ($this->relationLoaded('requestItems')) {
            $items = $this->requestItems;
        } else {
            $items = $this->requestItems()->with('itemDetail.item')->get();
        }

        if ($items->isEmpty()) {
            return [
                'dispatchable' => false,
                'reason' => 'This request has no items.',
                'items' => [],
            ];
        }

        // 4. Per-item breakdown
        $lines = $items->map(function (RequestItem $item) {
            $detail = $item->itemDetail;
            $inStock = $detail ? (float) $detail->stock : 0.0;
            $remaining = max(
                (float) $item->quantity - (float) ($item->quantity_received ?? 0),
                0
            );

            // How much can we actually dispatch for this line?
            $dispatchableQty = min($inStock, $remaining);

            return [
                'request_item_id' => $item->id,
                'item_name' => $detail?->item?->name ?? 'Unknown item',
                'item_unit' => $detail?->item?->unit,
                'requested' => $remaining,           // what's still needed
                'in_stock' => $inStock,
                'dispatchable_qty' => $dispatchableQty,     // min(stock, remaining)
                'can_dispatch' => $dispatchableQty > 0, // at least something
                'fully_covered' => $inStock >= $remaining,
            ];
        })->all();

        // 5. Overall dispatchable = at least one line has stock > 0
        $anyDispatchable = collect($lines)->contains(fn ($l) => $l['can_dispatch']);

        if (! $anyDispatchable) {
            return [
                'dispatchable' => false,
                'reason' => 'No items have enough stock to dispatch. Create a purchase order first.',
                'items' => $lines,
            ];
        }

        // 6. Optional: different reason if only partially covered
        $fullyCovered = collect($lines)->every(fn ($l) => $l['fully_covered']);

        return [
            'dispatchable' => true,
            'reason' => $fullyCovered
                ? null
                : 'Some items have limited stock. Partial dispatch will be created.',
            'items' => $lines,
        ];
    }

    /* ─────────────────────────────────────────────
       Dispatch check — for the PC's request card
       ───────────────────────────────────────────── */

    public function transports(): HasMany
    {
        return $this->hasMany(Transport::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }
}
