<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'casket_id',
    'quantity_change',
    'delivery_id',
    'return_slip_id',
    'manufactured_casket_id',
    'type',
    'note',
    'image_path',
])]
#[WithoutTimestamps()]
class CasketInventoryLog extends Model
{
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class);
    }

    public function manufacturedCasket(): BelongsTo
    {
        return $this->belongsTo(ManufacturedCasket::class);
    }
}
