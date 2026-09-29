<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'casket_id',
    'quantity_change',
    'type',
    'note',
])]
class CasketInventoryLog extends Model
{
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }
}
