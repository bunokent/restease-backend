<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_id',
    'note',
    'amount',
])]
class PayrollDeduction extends Model
{
    use HasUuids;

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class, 'payroll_id');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }
}
