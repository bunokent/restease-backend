<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'client_id',
    'service_package_id',
    'casket_id',
    'quantity',
    'status',
    'transferred_to_package_id',
    'transferred_from_package_id',
    'transferred_at',
    'transferred_by_user_id',
])]
#[WithoutTimestamps]
class ClientPackage extends Model
{
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    /**
     * The upgraded casket, when the package no longer carries the one that
     * is included in the service package.
     */
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function clientPackageDetails(): HasMany
    {
        return $this->hasMany(ClientPackageDetail::class);
    }

    public function funeralCase(): HasOne
    {
        return $this->hasOne(FuneralCase::class, 'client_package_id');
    }
}
