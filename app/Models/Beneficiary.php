<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'beneficiary_name',
    'beneficiary_birthdate',
    'beneficiary_relationship',
])]

class Beneficiary extends Model
{
    const UPDATED_AT = null;

    public function client_package_details()
    {
        return $this->hasMany(ClientPackageDetail::class);
    }
}
