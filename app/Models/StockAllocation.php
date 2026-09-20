<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'request_item_id',
    'item_detail_id',
    'quantity',
    'status',
])]
#[WithoutTimestamps]
class StockAllocation extends Model
{
    use HasUuids;

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }
}
