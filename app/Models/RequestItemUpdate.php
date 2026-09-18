<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'request_item_id',
    'edited_by',
    'item_detail_id',
    'quantity',
    'status',
    'reason',
    'needed_at',
    'created_at',
    'image_path',
    'image_url',
])]
#[WithoutTimestamps]
class RequestItemUpdate extends Model
{
    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }
}
