<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'casket_id',
    'quantity_change',
    'purchase_order_id',
    'type',
    'note',
])]
#[WithoutTimestamps()]
class CasketInventoryLog extends Model
{
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }
}
