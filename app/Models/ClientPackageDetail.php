<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'client_package_id',
    'installment_term',
    'total_amount',
    'payment_amount',
    'payment_frequency',
    'payment_status',
    'service_status',
    'service_start_date',
    'service_end_date',
    'payment_start_date',
    'payment_end_date',
    'certificate_no',
    'reinstatement_used',
    'consecutive_overdue_months',
    'first_inactivation_date',
    'reinstatement_date',
    'lapse_date',
    'lapse_reason',
])]

class ClientPackageDetail extends Model
{
    const UPDATED_AT = null;

    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }

    public function beneficiary(): HasOne
    {
        return $this->hasOne(Beneficiary::class);
    }

    public function paymentInvoices(): HasMany
    {
        return $this->hasMany(PaymentInvoice::class);
    }

    public function consolidatedPaymentInvoices(): HasMany
    {
        return $this->hasMany(ConsolidatedPaymentInvoice::class);
    }
}
