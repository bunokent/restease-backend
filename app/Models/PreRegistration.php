<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'applicant_type',
    'client_id',
    'service_package_id',
    'payment_frequency',
    'installment_term',
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'address',
    'contact_number',
    'email',
    'civil_status',
    'beneficiary_name',
    'beneficiary_birthdate',
    'beneficiary_relationship',
    'status',
    'remarks',
    'rejection_reason',
    'cancellation_reason',
    'cancelled_at',
    'reviewed_by',
    'reviewed_at',
    'client_package_id',
])]
class PreRegistration extends Model
{
    use HasUuids;

    protected $casts = [
        'installment_term' => 'integer',
        'reviewed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }
}
