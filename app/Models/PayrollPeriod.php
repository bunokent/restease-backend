<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollPeriodStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'role_id',
    'start_date',
    'end_date',
    'status',
    'closed_at',
])]
class PayrollPeriod extends Model
{
    use HasUuids;

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'payroll_period_id');
    }

    public function isOpen(): bool
    {
        return $this->status === PayrollPeriodStatus::Open->value;
    }

    public function isClosed(): bool
    {
        return $this->status === PayrollPeriodStatus::Closed->value;
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'closed_at' => 'datetime',
        ];
    }
}
