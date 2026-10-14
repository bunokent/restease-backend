<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Casket extends Model
{
    protected $fillable = [
        'type',
        'color',
        'size',
        'rop',
        'stock',
        'price',
    ];

    public function casketRequests(): HasMany
    {
        return $this->hasMany(CasketRequest::class);
    }

    public function casketInventoryLogs(): HasMany
    {
        return $this->hasMany(CasketInventoryLog::class);
    }

    public function itemDetail(): HasOne
    {
        return $this->hasOne(ItemDetail::class);
    }

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'rop' => 'float',
            'stock' => 'float',
            'created_at' => 'datetime',
        ];
    }
}
