<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_order_id',
    'item_detail_id',
    'quantity',
    'unit_price',
    'status',
    'total',
    'declined_reason',
    'number_of_deliveries',
    'fulfillment_status',
])]
#[WithoutTimestamps]
class PurchaseItem extends Model
{
    public function requestItems(): BelongsToMany
    {
        return $this->belongsToMany(RequestItem::class, 'purchase_request_items')
            ->withPivot(['quantity', 'quantity_received']);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }
}
