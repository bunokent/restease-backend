<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'transport_id',
    'request_item_id',
    'item_name',
    'item_unit',
    'quantity',
    'notes',
    'quantity_received',
])]
class TransportDelivery extends Model
{
    public function transport(): BelongsTo
    {
        return $this->belongsTo(Transport::class);
    }

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }
}
