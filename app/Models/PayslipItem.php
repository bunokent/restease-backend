<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'payslip_id',
    'source_type',
    'source_id',
    'role_id',
    'rate_type',
    'rate',
    'hours_worked',
    'amount',
])]
class PayslipItem extends Model
{
    use HasUuids;

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'hours_worked' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }
}
