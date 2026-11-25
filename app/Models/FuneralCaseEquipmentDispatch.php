<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'funeral_case_id',
    'item_detail_id',
    'quantity',
    'previous_quantity',
    'quantity_returned',
    'quantity_damaged',
    'quantity_lost',
    'status',
    'dispatched_by',
    'dispatched_at',
    'returned_at',
    'wake_overdue_notified_at',
    'client_request_id',
    'custodian_feedback',
    'reviewed_by',
    'reviewed_at',
])]
class FuneralCaseEquipmentDispatch extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_PARTIALLY_RETURNED = 'partially_returned';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_CANCELLED = 'cancelled';

    public function funeralCase(): BelongsTo
    {
        return $this->belongsTo(FuneralCase::class);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'dispatched_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(FuneralCaseEquipmentReturn::class, 'dispatch_id');
    }

    public function dispatchHistories(): HasMany
    {
        return $this->hasMany(FuneralCaseEquipmentDispatchHistory::class, 'dispatch_id')
            ->orderByDesc('dispatched_at');
    }

    /**
     * Quantity of this item still physically held by the wake.
     *
     * Damaged and lost units never come back, but they are no longer out in
     * the field either, so they are subtracted alongside the good returns.
     */
    public function getOutstandingQuantityAttribute(): float
    {
        return round(
            (float) $this->quantity
                - (float) $this->quantity_returned
                - (float) $this->quantity_damaged
                - (float) $this->quantity_lost,
            2
        );
    }

    /**
     * Whether any unit of this dispatch was damaged or lost.
     */
    public function getHasDamageOrLossAttribute(): bool
    {
        return ((float) $this->quantity_damaged + (float) $this->quantity_lost) > 0;
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'previous_quantity' => 'float',
            'quantity_returned' => 'float',
            'quantity_damaged' => 'float',
            'quantity_lost' => 'float',
            'dispatched_at' => 'datetime',
            'returned_at' => 'datetime',
            'wake_overdue_notified_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
