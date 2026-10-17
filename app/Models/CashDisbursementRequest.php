<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'request_number',
    'employee_id',
    'reviewed_by',
    'purpose',
    'expense_category',
    'requested_amount',
    'required_disbursement_date',
    'payment_method',
    'supporting_document_path',
    'supporting_document_url',
    'status',
    'reviewed_at',
    'rejection_reason',
    'actual_disbursed_amount',
    'disbursed_at',
    'actual_payment_method',
    'reference_number',
    'remarks',
])]
class CashDisbursementRequest extends Model
{
    use HasUuids;

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'actual_disbursed_amount' => 'decimal:2',
            'required_disbursement_date' => 'date',
            'disbursed_at' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }
}
