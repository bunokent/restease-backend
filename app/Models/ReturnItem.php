<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'return_slip_id',
    'delivery_item_id',
    'quantity',
    'reason',
    'resolution',
    'resolution_status',
    'receipt_number',
    'receipt_file',
    'receipt_url',
    'receipt_file_name',
    'refunded_amount',
    'refunded_at',
])]
#[WithoutTimestamps]
class ReturnItem extends Model
{
    use HasUuids;

    public function deliveryItem(): BelongsTo
    {
        return $this->belongsTo(DeliveryItem::class);
    }

    /**
     * Replacement delivery lines recorded against this return item.
     */
    public function deliveryItems(): BelongsToMany
    {
        return $this->belongsToMany(
            DeliveryItem::class,
            'delivery_return_item',
            'return_item_id',
            'delivery_item_id',
        );
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class);
    }
}
