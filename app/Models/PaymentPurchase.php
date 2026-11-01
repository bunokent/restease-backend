<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_order_id',
    'payment_cycle_id',
    'amount_paid',
    'tax_amount',
    'shipping_cost',
    'discount_amount',
    'payment_method',
    'reference_number',
    'receipt_number',
    'receipt_file',
    'receipt_url',
    'bank_name',
    'check_number',
    'check_date',
    'notes',
    'paid_at',
    'recorded_by',
    'created_at',
])]
#[WithoutTimestamps]
class PaymentPurchase extends Model
{
    use HasUuids;

    protected $table = 'payment_purchase';

    /**
     * The stored column is "payment_cycle_id"; expose it as "payment_batch_id".
     */
    protected $hidden = ['payment_cycle_id'];

    protected $appends = ['payment_batch_id'];

    public function getPaymentBatchIdAttribute(): ?string
    {
        return $this->attributes['payment_cycle_id'] ?? null;
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function paymentBatch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_cycle_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by');
    }

    /** The itemised lines of a pay-on-purchase payment. */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchasePaymentLine::class, 'payment_purchase_id');
    }

    protected function casts(): array
    {
        return [
            'amount_paid' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'check_date' => 'date',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
