<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One itemised line of a purchase payment: how much of a purchase item was
 * paid for, and at what unit cost.
 */
#[Fillable([
    'payment_purchase_id',
    'purchase_item_id',
    'quantity',
    'unit_cost',
    'total',
])]
#[WithoutTimestamps]
class PurchasePaymentLine extends Model
{
    use HasUuids;

    public function paymentPurchase(): BelongsTo
    {
        return $this->belongsTo(PaymentPurchase::class, 'payment_purchase_id');
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }
}
