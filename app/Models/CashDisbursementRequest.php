<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'request_number',
    'employee_id',
    'payroll_period_id',
    'purchase_order_id',
    'reviewed_by',
    'purpose',
    'expense_category',
    'requested_amount',
    'balance',
    'required_disbursement_date',
    'payment_method',
    'supporting_document_path',
    'supporting_document_url',
    'status',
    'reviewed_at',
    'rejection_reason',
    'return_reason',
    'returned_at',
    'actual_disbursed_amount',
    'disbursed_at',
    'actual_payment_method',
    'reference_number',
    'form_generated_at',
    'form_generated_by',
    'awaiting_signature_at',
    'signed_at',
    'completed_at',
    'completed_by',
    'remarks',
])]
class CashDisbursementRequest extends Model
{
    use HasUuids;

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** The payroll period this request settles, when raised from payroll. */
    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /** The purchase order this request pays for, when raised from one. */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    public function formGeneratedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'form_generated_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'completed_by');
    }

    /** History trail of the request — every edit and workflow step. */
    public function updates(): MorphMany
    {
        return $this->morphMany(CashRequestUpdate::class, 'requestable')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'actual_disbursed_amount' => 'decimal:2',
            'required_disbursement_date' => 'date',
            'disbursed_at' => 'date',
            'reviewed_at' => 'datetime',
            'returned_at' => 'datetime',
            'form_generated_at' => 'datetime',
            'awaiting_signature_at' => 'datetime',
            'signed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
