<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Casket extends Model
{
    protected $fillable = [
        'type',
        'color',
        'size',
        'price',
    ];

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
