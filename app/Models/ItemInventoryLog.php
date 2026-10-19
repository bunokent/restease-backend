<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'item_detail_id',
    'purchase_order_id',
    'delivery_id',
    'return_slip_id',
    'request_id',
    'funeral_case_id',
    'quantity_change',
    'type',
    'note',
])]
#[WithoutTimestamps]
class ItemInventoryLog extends Model
{
    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class);
    }

    public function funeralCase(): BelongsTo
    {
        return $this->belongsTo(FuneralCase::class);
    }
}
