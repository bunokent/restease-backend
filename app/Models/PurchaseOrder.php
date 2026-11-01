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
    'payment_cycle_id',
    'approved_by',
    'prepared_by',
    'declined_by',
    'po_number',
    'sub_total',
    'total',
    'tax_percentage',
    'tax_amount',
    'shipping_charge',
    'payment_method',
    'payment_terms',
    'remaining_balance',
    'status',
    'payment_status',
    'approved_at',
    'completed_at',
    'remarks',
    'declined_reason',
    'needed_at',
    'created_at',
])]
#[WithoutTimestamps]

class PurchaseOrder extends Model
{
    use HasUuids;

    /**
     * The stored column is "payment_cycle_id"; expose it as "payment_batch_id".
     */
    protected $hidden = ['payment_cycle_id'];

    protected $appends = ['payment_batch_id'];

    public function getPaymentBatchIdAttribute(): ?string
    {
        return $this->attributes['payment_cycle_id'] ?? null;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function paymentBatch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_cycle_id');
    }

    public function paymentPurchases(): HasMany
    {
        return $this->hasMany(PaymentPurchase::class);
    }

    /** The cash disbursements raised to pay for this order. */
    public function cashDisbursements(): HasMany
    {
        return $this->hasMany(CashDisbursementRequest::class, 'purchase_order_id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(PurchaseOrderUpdate::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'prepared_by');
    }

    public function declinedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'declined_by');
    }

    protected function casts(): array
    {
        return [
            'needed_at' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
            'po_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
