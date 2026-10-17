<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'payroll_id',
    'source_type',
    'source_id',
    'role_id',
    'rate_type',
    'rate',
    'amount',
])]
class PayrollItem extends Model
{
    use HasUuids;

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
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
            'amount' => 'decimal:2',
        ];
    }
}
