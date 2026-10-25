<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'supplier_id',
    'code',
    'start_date',
    'end_date',
    'cutoff_time',
    'total',
    'remaining_balance',
    'status',
    'paid_at',
    'created_at',
])]
#[WithoutTimestamps]
class PaymentBatch extends Model
{
    use HasUuids;

    /**
     * The physical table still uses the legacy "payment_cycles" name.
     */
    protected $table = 'payment_cycles';

    /**
     * The stored column is "cycle_code"; expose it as "code".
     */
    protected $hidden = ['cycle_code'];

    protected $appends = ['code'];

    public function getCodeAttribute(): ?string
    {
        return $this->attributes['cycle_code'] ?? null;
    }

    public function setCodeAttribute(?string $value): void
    {
        $this->attributes['cycle_code'] = $value;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'payment_cycle_id');
    }

    public function paymentPurchases(): HasMany
    {
        return $this->hasMany(PaymentPurchase::class, 'payment_cycle_id');
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'total' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
