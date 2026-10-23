<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'type',
    'unit',
    'is_wake_item',
])]
#[WithoutTimestamps]
class Item extends Model
{
    use HasUuids;

    public function itemDetails(): HasMany
    {
        return $this->hasMany(ItemDetail::class);
    }

    protected function casts(): array
    {
        return [
            'is_wake_item' => 'boolean',
            'created_at' => 'date',
        ];
    }
}
