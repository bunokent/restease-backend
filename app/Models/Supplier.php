<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Propaganistas\LaravelPhone\Casts\RawPhoneNumberCast;

#[Fillable([
    'name',
    'email',
    'contact_person',
    'contact_number',
    'address',
    'status',
    'since',
])]
#[WithoutTimestamps]
class Supplier extends Model
{
    use HasUuids;

    public function supplierItems(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }

    public function itemDetails(): BelongsToMany
    {
        return $this->belongsToMany(ItemDetail::class, 'supplier_items')
            ->using(SupplierItem::class)
            ->withPivot(['price', 'id']);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function paymentBatches(): HasMany
    {
        return $this->hasMany(PaymentBatch::class, 'supplier_id');
    }

    protected function casts(): array
    {
        return [
            'contact_number' => RawPhoneNumberCast::class.':PH',
        ];
    }
}
