<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'role_id',
    'casket_id',
    'day_rate',
    'night_rate',
    'effective_from',
    'effective_to',
    'created_by',
])]
class PayRate extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'day_rate' => 'decimal:2',
            'night_rate' => 'decimal:2',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * The casket a manufacturing rate applies to (null for role-wide rates
     * such as the driver's hourly rate).
     */
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    /**
     * Whether this rate is in effect today.
     */
    public function isActive(): bool
    {
        $today = today();

        return $this->effective_from->lessThanOrEqualTo($today)
            && ($this->effective_to === null || $this->effective_to->greaterThanOrEqualTo($today));
    }

    /**
     * A flat-rate pay rate has no night differential.
     */
    public function isFlatRate(): bool
    {
        return $this->night_rate === null;
    }
}
