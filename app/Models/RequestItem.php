<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_id',
    'item_detail_id',
    'quantity',
    'status',
    'reason',
    'needed_at',
])]

class RequestItem extends Model
{
    const UPDATED_AT = null;

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }

    public function requestItemUpdates(): HasMany
    {
        return $this->hasMany(RequestItemUpdate::class);
    }
}
