<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'client_package_detail_id',
    'name',
    'beneficiary_birthdate',
    'beneficiary_relationship',
    'status',
])]

class Beneficiary extends Model
{
    const UPDATED_AT = null;

    public function clientPackageDetail(): BelongsTo
    {
        return $this->belongsTo(ClientPackageDetail::class);
    }
}
