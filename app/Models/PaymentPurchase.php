<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'purchase_order_id',
    'payment_cycle_id',
    'amount_paid',
    'payment_method',
    'reference_number',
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

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function paymentCycle(): BelongsTo
    {
        return $this->belongsTo(PaymentCycle::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by');
    }

    protected function casts(): array
    {
        return [
            'amount_paid' => 'decimal:2',
            'check_date' => 'date',
            'paid_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
