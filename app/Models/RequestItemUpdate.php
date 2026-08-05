<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'request_item_id',
    'employee_id',
    'item_detail_id',
    'quantity',
    'status',
    'reason',
    'needed_at',
])]

class RequestItemUpdate extends Model
{
    const UPDATED_AT = null;

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }
}
