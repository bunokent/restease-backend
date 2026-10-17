<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'payroll_period_id',
    'employee_id',
    'role_id',
    'task_count',
    'gross_amount',
    'total_deductions',
    'total_bonuses',
    'net_amount',
    'status',
])]
class Payroll extends Model
{
    use HasUuids;

    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(PayrollDeduction::class)->orderBy('created_at');
    }

    public function bonuses(): HasMany
    {
        return $this->hasMany(PayrollBonus::class)->orderBy('created_at');
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft->value;
    }

    public function isFinalized(): bool
    {
        return $this->status === PayrollStatus::Finalized->value;
    }

    public function isPaid(): bool
    {
        return $this->status === PayrollStatus::Paid->value;
    }

    /**
     * A payroll that can no longer change (paid or void).
     */
    public function isSettled(): bool
    {
        return in_array($this->status, [PayrollStatus::Paid->value, PayrollStatus::Void->value], true);
    }

    /**
     * Recalculate net_amount from gross - deductions + bonuses.
     */
    public function recalculateNet(): void
    {
        $this->net_amount = round(
            (float) $this->gross_amount - (float) $this->total_deductions + (float) $this->total_bonuses,
            2,
        );
    }

    protected function casts(): array
    {
        return [
            'task_count' => 'integer',
            'gross_amount' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'total_bonuses' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }
}
