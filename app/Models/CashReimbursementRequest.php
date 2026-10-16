<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reimbursement_number',
    'employee_id',
    'reviewed_by',
    'expense_date',
    'expense_category',
    'expense_description',
    'business_justification',
    'reimbursement_amount',
    'receipt_path',
    'receipt_url',
    'payment_method',
    'status',
    'reviewed_at',
    'rejection_reason',
    'actual_reimbursed_amount',
    'paid_at',
    'payment_reference_number',
    'remarks',
])]
class CashReimbursementRequest extends Model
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
            'reimbursement_amount' => 'decimal:2',
            'actual_reimbursed_amount' => 'decimal:2',
            'expense_date' => 'date',
            'paid_at' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }
}
