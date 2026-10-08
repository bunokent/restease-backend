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

        // 4. Per-item breakdown — include ALL lines
        $lines = $items->map(function (RequestItem $item) {
            $detail = $item->itemDetail;
            $inStock = $detail ? (float) $detail->stock : 0.0;
            $received = (float) ($item->quantity_received ?? 0);
            $quantity = (float) $item->quantity;

            $remaining = max($quantity - $received, 0);
            $isCompleted = $received >= $quantity;   // ✅ new flag

            $dispatchableQty = min($inStock, $remaining);

            return [
                'request_item_id' => $item->id,
                'item_name' => $detail?->item?->name ?? 'Unknown item',
                'item_unit' => $detail?->item?->unit,
                'quantity' => $quantity,           // ✅ original requested
                'quantity_received' => $received,           // ✅ how many delivered so far
                'requested' => $remaining,          // still needed
                'in_stock' => $inStock,
                'dispatchable_qty' => $dispatchableQty,
                'can_dispatch' => ! $isCompleted && $dispatchableQty > 0,  // ✅ completed lines can't dispatch
                'fully_covered' => $inStock >= $remaining,
                'is_completed' => $isCompleted,        // ✅ new
            ];
        })->all();

        // 5. Check for pending items only
        $pendingLines = collect($lines)->where('is_completed', false);

        // If all items are completed
        if ($pendingLines->isEmpty()) {
            return [
                'dispatchable' => false,
                'reason' => 'All items have been received. Request is complete.',
                'items' => $lines,   // still return everything
            ];
        }

        // 6. At least one pending line has stock
        $anyDispatchable = $pendingLines->contains(fn ($l) => $l['can_dispatch']);

        if (! $anyDispatchable) {
            return [
                'dispatchable' => false,
                'reason' => 'No pending items have stock. Create a purchase order first.',
                'items' => $lines,
            ];
        }

        // 7. Partial vs full across pending lines only
        $fullyCovered = $pendingLines->every(fn ($l) => $l['fully_covered']);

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
