<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'client_package_id',
    'client_id',
    'beneficiary_id',
    'mode_of_payment',
    'start_date',
    'end_date',
])]

class ClientPackageDetail extends Model
{
    const UPDATED_AT = null;

    public function client_package()
    {
        return $this->belongsTo(ClientPackage::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function beneficiary()
    {
        return $this->belongsTo(Beneficiary::class);
    }
}
