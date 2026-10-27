<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'advance_number',
    'employee_id',
    'reviewed_by',
    'advance_amount',
    'required_date',
    'payment_method',
    'status',
    'payment_status',
    'reviewed_at',
    'rejection_reason',
    'return_reason',
    'returned_at',
    'actual_released_amount',
    'released_at',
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
class CashAdvanceRequest extends Model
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

    public function payslips(): BelongsToMany
    {
        return $this->belongsToMany(Payslip::class, 'cash_advance_payslip', 'cash_advance_request_id', 'payslip_id')
            ->withPivot('amount')
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'advance_amount' => 'decimal:2',
            'actual_released_amount' => 'decimal:2',
            'required_date' => 'date',
            'released_at' => 'date',
            'reviewed_at' => 'datetime',
            'returned_at' => 'datetime',
            'form_generated_at' => 'datetime',
            'awaiting_signature_at' => 'datetime',
            'signed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
