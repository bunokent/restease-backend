<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'type',
    'unit',
])]
#[WithoutTimestamps]
class Item extends Model
{
    use HasUuids;

    public function details(): HasMany
    {
        return $this->hasMany(ItemDetail::class);
    }

    public function inventories(): HasMany
    {
        return $this->hasMany(ItemInventory::class);
    }

    public function supplierItem(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)
            ->using(SupplierItem::class)
            ->withPivot('price');
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'date'
        ];
    }
}
