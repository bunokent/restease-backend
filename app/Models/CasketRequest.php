<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CasketRequest extends Model
{
    protected $fillable = [
        'casket_id',
        'deadline',
        'custom_size',
        'custom_color',
        'custom_price',
    ];

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function manufacturedCasket(): HasOne
    {
        return $this->hasOne(ManufacturedCasket::class);
    }

    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'custom_price' => 'float',
            'created_at' => 'datetime',
        ];
    }
}
