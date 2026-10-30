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
        'size',
        'rop',
        'stock',
        'price',
        'is_purchasable',
    ];

    protected $casts = [
        'price' => 'float',
    ];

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

    // A purchased casket is linked to its item through item_details.casket_id;
    // stock for purchased caskets lives on that item detail.
    public function itemDetail(): HasOne
    {
        return $this->hasOne(ItemDetail::class);
    }

    /** The manufacturing pay rates recorded for this casket. */
    public function payRates(): HasMany
    {
        return $this->hasMany(PayRate::class);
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
