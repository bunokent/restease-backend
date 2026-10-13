<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'delivery_id',
    'purchase_item_id',
    'quantity',
    'quantity_returned',
])]
#[WithoutTimestamps]
class DeliveryItem extends Model
{
    use HasUuids;

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    /**
     * Return items this (replacement) delivery line fulfills.
     */
    public function replacementReturns(): BelongsToMany
    {
        return $this->belongsToMany(
            ReturnItem::class,
            'delivery_return_item',
            'delivery_item_id',
            'return_item_id',
        );
    }
}
