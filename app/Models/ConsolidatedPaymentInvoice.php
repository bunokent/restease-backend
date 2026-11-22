<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_package_detail_id',
    'inv_number',
    'installment_count',
    'amount_paid',
    'payment_method',
    'reference_number',
    'notes',
    'paid_at',
])]
class ConsolidatedPaymentInvoice extends Model
{
    const UPDATED_AT = null;

    public function clientPackageDetail(): BelongsTo
    {
        return $this->belongsTo(ClientPackageDetail::class);
    }

    public function paymentInvoices(): HasMany
    {
        return $this->hasMany(PaymentInvoice::class);
    }
}
