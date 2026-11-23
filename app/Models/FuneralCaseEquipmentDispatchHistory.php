<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'dispatch_id',
    'funeral_case_id',
    'item_detail_id',
    'quantity',
    'dispatched_by',
    'dispatched_at',
    'client_request_id',
])]
class FuneralCaseEquipmentDispatchHistory extends Model
{
    use HasUuids;

    public $timestamps = false;

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(FuneralCaseEquipmentDispatch::class, 'dispatch_id');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'dispatched_by');
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'dispatched_at' => 'datetime',
        ];
    }
}
