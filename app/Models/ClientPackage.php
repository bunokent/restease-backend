<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'service_package_id',
    'quantity',
    'status',
])]

class ClientPackage extends Model
{
    const UPDATED_AT = null;

    public function service_package()
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function client_package_detail(): HasMany
    {
        return $this->hasMany(ClientPackageDetail::class);
    }
}
