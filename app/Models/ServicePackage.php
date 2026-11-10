<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'casket_id',
    'includes_cremation',
    'name',
    'description',
    'status',
    'available_payment_frequencies',
    'price',
    'base_price',
    'discount',
])]

class ServicePackage extends Model
{
    const UPDATED_AT = null;

    protected $casts = [
        'available_payment_frequencies' => 'array',
        'price' => 'float',
        'base_price' => 'float',
        'discount' => 'float',
        'includes_cremation' => 'boolean',
    ];

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function inclusions(): BelongsToMany
    {
        return $this->belongsToMany(Inclusion::class, 'service_package_inclusions');
    }

    public function clientPackages(): HasMany
    {
        return $this->hasMany(ClientPackage::class);
    }
}
