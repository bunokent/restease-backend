<?php


declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Casket extends Model
{


    protected $fillable = [
        'type',
        'size',
        'color',
        'price',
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
}