<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'invoice_number',
    'supplier_id',
    'delivery_id',
    'purchase_order_id',
    'recorded_by',
    'invoice_file',
    'invoice_file_url',
    'invoice_file_name',
    'sub_total',
    'tax_amount',
    'shipping_cost',
    'total',
    'remaining_balance',
    'payment_batch_id',
    'payment_status',
    'paid_at',
    'issued_at',
])]
#[WithoutTimestamps]
class Invoice extends Model
{
    use HasUuids;

    /** The supplier this invoice belongs to (mirrors its purchase order's). */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function paymentBatch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_batch_id');
    }

    /** The employee who recorded the invoice. */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by');
    }

    /** The audit trail of edits made to the invoice. */
    public function updates(): HasMany
    {
        return $this->hasMany(InvoiceUpdate::class)->orderBy('created_at');
    }

    /** Payments recorded against this invoice. */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('created_at');
    }

    protected function casts(): array
    {
        return [
            'sub_total' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'total' => 'decimal:2',
            'remaining_balance' => 'decimal:2',
            'paid_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }
}
