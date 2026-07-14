<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $casket_id
 * @property string $deadline
 * @property string|null $custom_size
 * @property string|null $custom_color
 * @property float|null $custom_price
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
#[Fillable([
    'casket_id',
    'deadline',
    'custom_size',
    'custom_color',
    'custom_price',
])]
class CasketRequest extends Model
{
    const UPDATED_AT = null;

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