<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'casket_id',
    'name',
    'description',
    'terms',
    'payment_frequency',
    'price',
    'base_price',
])]

class ServicePackage extends Model
{
    const UPDATED_AT = null;

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function inclusions(): HasMany
    {
        return $this->hasMany(Inclusion::class);
    }

    public function client_packages(): HasMany
    {
        return $this->hasMany(ClientPackage::class);
    }
}
