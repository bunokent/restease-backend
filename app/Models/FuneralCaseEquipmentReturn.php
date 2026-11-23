<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'dispatch_id',
    'quantity',
    'quantity_damaged',
    'quantity_lost',
    'notes',
    'returned_by',
    'recorded_by',
    'returned_at',
])]
class FuneralCaseEquipmentReturn extends Model
{
    use HasUuids;

    /**
     * The table only tracks `created_at` (via the DB default); there is no
     * `updated_at`, and return rows are immutable.
     */
    public $timestamps = false;

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(FuneralCaseEquipmentDispatch::class, 'dispatch_id');
    }

    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'returned_by');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by');
    }

    public function returnHistories(): HasMany
    {
        return $this->hasMany(FuneralCaseEquipmentReturnHistory::class, 'return_id')
            ->orderByDesc('returned_at');
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'quantity_damaged' => 'float',
            'quantity_lost' => 'float',
            'returned_at' => 'datetime',
        ];
    }
}
