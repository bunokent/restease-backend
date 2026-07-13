<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'type',
    'color',
    'size',
    'price',
])]
class Casket extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    public function servicePackage(): HasOne
    {
        return $this->hasOne(ServicePackage::class);
    }

    public function casketRequests(): HasMany
    {
        return $this->hasMany(CasketRequest::class);
    }

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'created_at' => 'datetime',
        ];
    }
}