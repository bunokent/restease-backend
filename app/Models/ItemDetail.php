<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'item_id',
    'casket_id',
    'item_number',
    'description',
    'image',
    'stock',
    'quantity_change',
    'rop',
    'type',
    'note',
])]
#[WithoutTimestamps]
class ItemDetail extends Model
{
    use HasUuids;

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }

    public function supplierItems(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'supplier_items')
            ->using(SupplierItem::class)
            ->withPivot(['price', 'id']);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function itemInventoryLogs(): HasMany
    {
        return $this->hasMany(ItemInventoryLog::class);
    }

    public function stockAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class);
    }
}
