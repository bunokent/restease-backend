<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'edited_by',
    'request_id',
    'item_detail_id',
    'quantity',
    'status',
    'reason',
    'declined_reason',
    'needed_at',
    'created_at',
    'image_path',
    'image_url',
    'quantity_received',
])]

#[WithoutTimestamps]
class RequestItem extends Model
{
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
        return $this->hasMany(RequestItemUpdate::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function purchaseItems(): BelongsToMany
    {
        return $this->belongsToMany(PurchaseItem::class, 'purchase_request_items')
            ->withPivot(['quantity']);
    }

    public function stockAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class);
    }
}
