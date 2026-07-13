<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'casket_id',
    'deadline',
    'custom_size',
    'custom_color',
    'custom_price',
])]
class CasketRequest extends Model
{
    use HasUuids;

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
            'updated_at' => 'datetime'
           
        ];
    }
}