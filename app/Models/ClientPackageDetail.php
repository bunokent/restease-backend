<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_package_id',
    'installment_term',
    'total_amount',
    'amount_per_installment',
    'mode_of_payment',
    'payment_status',
    'service_status',
    'service_start_date',
    'service_end_date',
    'payment_start_date',
    'payment_end_date',
])]

class ClientPackageDetail extends Model
{
    const UPDATED_AT = null;

    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    public function paymentInvoices(): HasMany
    {
        return $this->hasMany(PaymentInvoice::class);
    }
}
