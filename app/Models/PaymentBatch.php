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
    // Late-interest terms for the batch.
    'interest_start_date',
    'late_rate_percent',
    'late_interest_date',
    'late_interest_amount',
    'late_interest_applied_at',
    'created_at',
])]
#[WithoutTimestamps]
class PaymentBatch extends Model
{
    use HasUuids;

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * The net_15 invoices grouped into this batch.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'payment_batch_id');
    }

    public function paymentPurchases(): HasMany
    {
        return $this->hasMany(PaymentPurchase::class, 'payment_batch_id');
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'total' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
            'interest_start_date' => 'date:Y-m-d',
            'late_rate_percent' => 'decimal:2',
            'late_interest_date' => 'date:Y-m-d',
            'late_interest_amount' => 'decimal:2',
            'late_interest_applied_at' => 'datetime',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
