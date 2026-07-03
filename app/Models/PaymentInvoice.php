<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'client_package_id',
    'inv_number',
    'inv_date',
    'due_date',
    'status',
    'sub_total',
    'tax_amount',
    'total_amount',
    'payment_method',
])]

class PaymentInvoice extends Model
{
    const UPDATED_AT = null;

    public function clientPackage()
    {
        return $this->belongsTo(ClientPackage::class);
    }
}
