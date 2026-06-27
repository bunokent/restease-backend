<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'type',
    'color',
    'size',
    'price',
])]

class Casket extends Model
{
    const UPDATED_AT = null;

    public function service_package(): HasOne
    {
        return $this->hasOne(Service_Package::class);
    }
}
