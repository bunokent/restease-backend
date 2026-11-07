<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'payroll_period_id',
    'employee_id',
    'role_id',
    'task_count',
    'gross_amount',
    'total_deductions',
    'net_amount',
    'status',
    'payslip_number',
    'received_at',
])]
class Payslip extends Model
{
    use HasUuids;

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payslipItems(): HasMany
    {
        return $this->hasMany(PayslipItem::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(PayrollDeduction::class, 'payroll_id')->orderBy('created_at');
    }

    public function cashAdvanceRequests(): BelongsToMany
    {
        return $this->belongsToMany(CashAdvanceRequest::class, 'cash_advance_payslip', 'payslip_id', 'cash_advance_request_id')
            ->withPivot('amount')
            ->withTimestamps();
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft->value;
    }

    public function isFinalized(): bool
    {
        return $this->status === PayrollStatus::Finalized->value;
    }

    public function isReceived(): bool
    {
        return $this->status === PayrollStatus::Received->value;
    }

    /**
     * A payslip that can no longer change (received or void).
     */
    public function isSettled(): bool
    {
        return in_array($this->status, [PayrollStatus::Received->value, PayrollStatus::Void->value], true);
    }

    /**
     * Recalculate net_amount from gross - deductions.
     */
    public function recalculateNet(): void
    {
        $this->net_amount = round(
            (float) $this->gross_amount - (float) $this->total_deductions,
            2,
        );
    }

    protected function casts(): array
    {
        return [
            'task_count' => 'integer',
            'gross_amount' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'received_at' => 'date:Y-m-d',
        ];
    }
}
