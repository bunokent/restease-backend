<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'return_id',
    'funeral_case_id',
    'dispatch_id',
    'item_detail_id',
    'quantity',
    'quantity_damaged',
    'quantity_lost',
    'notes',
    'returned_by',
    'returned_at',
])]
class FuneralCaseEquipmentReturnHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    public function return(): BelongsTo
    {
        return $this->belongsTo(FuneralCaseEquipmentReturn::class, 'return_id');
    }

    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'returned_by');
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
