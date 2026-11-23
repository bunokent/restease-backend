<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'casket_id',
    'includes_cremation',
    'name',
    'description',
    'status',
    'available_payment_frequencies',
    'price',
    'base_price',
    'discount',
    'one_time_payment_discount',
])]

class ServicePackage extends Model
{
    const UPDATED_AT = null;

    protected $casts = [
        'available_payment_frequencies' => 'array',
        'price' => 'float',
        'base_price' => 'float',
        'discount' => 'float',
        'one_time_payment_discount' => 'float',
        'includes_cremation' => 'boolean',
    ];

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function inclusions(): BelongsToMany
    {
        return $this->belongsToMany(Inclusion::class, 'service_package_inclusions');
    }

    public function clientPackages(): HasMany
    {
        return $this->hasMany(ClientPackage::class);
    }

    /**
     * The price a customer pays for the given payment frequency.
     *
     * When the customer pays via `one_time_payment` and the package carries a
     * `one_time_payment_discount`, the discounted price is returned. Otherwise
     * the regular `price` is returned.
     */
    public function effectivePrice(string $frequency): float
    {
        $price = (float) $this->price;

        if ($frequency === 'one_time_payment'
            && $this->one_time_payment_discount !== null
            && $this->one_time_payment_discount > 0) {
            return round($price * (1 - (float) $this->one_time_payment_discount / 100), 2);
        }

        return $price;
    }

    /**
     * The one-time payment discount percentage, or null when none is set.
     */
    public function oneTimePaymentDiscount(): ?float
    {
        return $this->one_time_payment_discount !== null
            ? (float) $this->one_time_payment_discount
            : null;
    }
}
