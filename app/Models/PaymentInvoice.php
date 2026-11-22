<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'client_package_detail_id',
    'consolidated_payment_invoice_id',
    'inv_number',
    'installment_number',
    'amount_due',
    'amount_paid',
    'status',
    'is_historical',
    'payment_method',
    'account_name',
    'reference_number',
    'bank_name',
    'card_type',
    'check_number',
    'check_date',
    'paid_at',
    'notes',
])]

class PaymentInvoice extends Model
{
    const UPDATED_AT = null;

    public function clientPackageDetail(): BelongsTo
    {
        return $this->belongsTo(ClientPackageDetail::class);
    }

    public function consolidatedPaymentInvoice(): BelongsTo
    {
        return $this->belongsTo(ConsolidatedPaymentInvoice::class);
    }
}
