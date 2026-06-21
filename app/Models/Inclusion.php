<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'service_package_id',
    'name',
    'description',
])]

class Inclusion extends Model
{
    const UPDATED_AT = null;

    public function service_package(): BelongsTo
    {
        return $this->belongsTo(Service_Package::class);
    }
}
