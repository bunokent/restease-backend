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
        'delivered',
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

        // 2. Active transport check — reuse loaded relation if available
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

        // 3. Fetch request items — reuse loaded relation if available
        if ($this->relationLoaded('requestItems')) {
            $items = $this->requestItems;
        } else {
            $items = $this->requestItems()
                ->with('itemDetail.item')
                ->get();
        }

        if ($items->isEmpty()) {
            return [
                'dispatchable' => false,
                'reason' => 'This request has no items.',
                'items' => [],
            ];
        }

        // 4. Per-item stock comparison
        $lines = $items->map(function (RequestItem $item) {
            $detail = $item->itemDetail;
            $inStock = $detail ? (float) $detail->stock : 0.0;
            $requested = (float) $item->quantity;

            return [
                'request_item_id' => $item->id,
                'item_name' => $detail?->item?->name ?? 'Unknown item',
                'item_unit' => $detail?->item?->unit,
                'requested' => $requested,
                'in_stock' => $inStock,
                'sufficient' => $inStock >= $requested,
            ];
        })->all();

        $allSufficient = collect($lines)->every(fn ($l) => $l['sufficient']);

        return [
            'dispatchable' => $allSufficient,
            'reason' => $allSufficient
                ? null
                : 'Some items do not have enough stock. Create a purchase order first.',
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
