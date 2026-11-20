<?php

namespace App\Models;

use App\Enums\WarrantyUnit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'delivery_id',
    'purchase_item_id',
    'quantity',
    'quantity_returned',
    'warranty',
    'warranty_unit',
])]
#[WithoutTimestamps]
class DeliveryItem extends Model
{
    use HasUuids;

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    /**
     * Return items this (replacement) delivery line fulfills.
     */
    public function replacementReturns(): BelongsToMany
    {
        return $this->belongsToMany(
            ReturnItem::class,
            'delivery_return_item',
            'delivery_item_id',
            'return_item_id',
        );
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'quantity_returned' => 'float',
            'warranty' => 'integer',
        ];
    }

    /**
     * The moment the warranty on this line expires, counted from the
     * delivery's `delivered_at`. Null when no warranty was recorded.
     */
    public function warrantyExpiresAt(): ?Carbon
    {
        $unit = WarrantyUnit::tryFrom((string) $this->warranty_unit);

        if ($this->warranty === null || $unit === null) {
            return null;
        }

        $deliveredAt = $this->delivery?->delivered_at;

        if ($deliveredAt === null) {
            return null;
        }

        return $unit->addTo(Carbon::parse($deliveredAt), (int) $this->warranty);
    }

    /**
     * Whether this line can still be returned — a line without a warranty
     * never expires; one with a warranty is covered until its expiry date.
     */
    public function isUnderWarranty(?Carbon $now = null): bool
    {
        $expiresAt = $this->warrantyExpiresAt();

        if ($expiresAt === null) {
            return true;
        }

        return $expiresAt->gte($now ?? now());
    }
}
