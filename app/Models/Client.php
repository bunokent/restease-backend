<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'address',
    'contact_number',
    'civil_status',
    'status',
])]

class Client extends Model
{
    const UPDATED_AT = null;

    public function client_package_details()
    {
        return $this->hasMany(ClientPackageDetail::class);
    }
}
