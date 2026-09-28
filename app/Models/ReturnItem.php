<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'delivery_item_id',
    'replacement_delivery_id',
    'quantity',
    'reason',
    'returned_at',
    'resolution',
    'receipt_number',
    'refunded_amount',
])]
#[WithoutTimestamps]
class ReturnItem extends Model
{
    use HasUuids;

    public function deliveryItem(): BelongsTo
    {
        return $this->belongsTo(DeliveryItem::class);
    }

    public function replacementDelivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class, 'replacement_delivery_id');
    }
}
