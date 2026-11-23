<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'funeral_case_id',
    'driver_id',
    'vehicle_id',
    'assigned_by',
    'status',
    'assigned_at',
    'picked_up_at',
    'in_transit_at',
    'completed_at',
    'confirmed_by',
    'completion_notes',
    'completion_photo_path',
    'failure_reason',
    'override_reason',
    'overridden_by',
    'overridden_at',
])]
class IntermentAssignment extends Model
{
    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUSED = 'refused';

    public const ACTIVE_STATUSES = [
        self::STATUS_ASSIGNED,
        self::STATUS_PICKED_UP,
        self::STATUS_IN_TRANSIT,
    ];

    public function funeralCase(): BelongsTo
    {
        return $this->belongsTo(FuneralCase::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'driver_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'confirmed_by');
    }

    /**
     * The admin/frontdesk who overrode the interment buffer, if any.
     */
    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'overridden_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'in_transit_at' => 'datetime',
            'completed_at' => 'datetime',
            'overridden_at' => 'datetime',
        ];
    }
}
