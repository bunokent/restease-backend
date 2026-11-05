<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'address',
    'contact_number',
    'email',
    'civil_status',
    'status',
])]
#[WithoutTimestamps]
class Client extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    public function clientPackages(): HasMany
    {
        return $this->hasMany(ClientPackage::class);
    }

    /**
     * The client's single, optional review of the service.
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
