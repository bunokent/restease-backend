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
        'size',
        'color',
        'rop',
        'stock',
        'price',
        'is_purchasable',
        'image_path',
        'image_paths',
    ];

    // Only ONE casts method allowed
    protected function casts(): array
    {
        return [
            'price' => 'float',
            'rop' => 'float',
            'stock' => 'float',
            'is_purchasable' => 'boolean',
            'image_paths' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function getNameAttribute(): string
    {
        $parts = array_filter([$this->color, $this->type]);

        return $parts ? implode(' ', $parts).' Casket' : 'Casket';
    }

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

    public function payRates(): HasMany
    {
        return $this->hasMany(PayRate::class);
    }
}
