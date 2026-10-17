<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_id',
    'type',
    'amount',
    'paid_at',
    'invoice_number',
    'cheque_number',
    'bank_name',
    'account_number',
    'cheque_date',
    'remarks',
    'created_by',
])]
class PayrollPayment extends Model
{
    use HasUuids;

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'date',
            'cheque_date' => 'date',
        ];
    }
}
