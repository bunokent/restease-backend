<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'transport_number',
    'request_id',
    'rider_id',
    'dispatched_by',
    'status',
    'scheduled_at',
    'picked_up_at',
    'delivered_at',
    'completed_at',
    'recipient_name',
    'recipient_phone',
    'delivery_address',
    'notes',
    'rider_notes',
    'failure_reason',
    'proof_of_delivery_path',
    'proof_of_delivery_url',
    'received_by_name',
    'acknowledgement_receipt_path',
    'acknowledgement_receipt_url',
])]
class Transport extends Model
{
    /**
     * Statuses that mean "this transport is still in flight".
     * Used to block re-dispatch of the same request.
     */
    public const ACTIVE_STATUSES = [
        'pending',
        'assigned',
        'picked_up',
        'in_transit',
        'delivered',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'rider_id');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'dispatched_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransportDelivery::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
