<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'job_request_id',
    'fulfillment_number',
    'service_description',
    'provider_type',
    'provider_employee_id',
    'service_provider',
    'provider_contact',
    'service_date',
    'quantity',
    'unit_price',
    'estimated_cost',
    'total_cost',
    'cost_adjustment_reason',
    'cost_adjusted_by',
    'mode_of_payment',
    'status',
    'remarks',
    'created_by',
    'completed_at',
])]
#[WithoutTimestamps]
class JobFulfillment extends Model
{
    /** Service providers are either in-house employees or third parties. */
    public const PROVIDER_IN_HOUSE = 'in-house';

    public const PROVIDER_THIRD_PARTY = 'third-party';

    /** Lifecycle of a fulfillment record. */
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_PENDING_VERIFICATION = 'pending_verification';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'estimated_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class);
    }

    /** Internal service provider, when the work is done by an employee. */
    public function providerEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'provider_employee_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function costAdjustedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'cost_adjusted_by');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(JobFulfillmentProof::class);
    }

    /** True while the record still blocks the job request from moving on. */
    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_IN_PROGRESS, self::STATUS_PENDING_VERIFICATION], true);
    }

    /**
     * Sequential-looking, unique fulfillment number: FUL-2026-000123.
     */
    public static function generateFulfillmentNumber(): string
    {
        $prefix = 'FUL-'.now()->format('Y').'-';

        $sequence = (int) self::query()
            ->where('fulfillment_number', 'like', $prefix.'%')
            ->count() + 1;

        do {
            $number = $prefix.Str::padLeft((string) $sequence, 6, '0');
            $sequence++;
        } while (self::where('fulfillment_number', $number)->exists());

        return $number;
    }

    /**
     * Resolve the internal/external provider fields from a validated payload.
     * Internal providers point at an employee record; external ones store a
     * free-text name (company or individual).
     *
     * @param  array<string, mixed>  $data
     */
    public function applyProvider(array $data): self
    {
        if (($data['provider_type'] ?? null) === self::PROVIDER_IN_HOUSE) {
            $this->provider_type = self::PROVIDER_IN_HOUSE;
            $this->provider_employee_id = $data['provider_employee_id'] ?? null;
            $this->service_provider = null;
            $this->provider_contact = null;

            return $this;
        }

        if (array_key_exists('provider_type', $data)) {
            $this->provider_type = self::PROVIDER_THIRD_PARTY;
        }
        $this->provider_employee_id = null;
        $this->service_provider = $data['service_provider'] ?? $this->service_provider;
        $this->provider_contact = $data['provider_contact'] ?? $this->provider_contact;

        return $this;
    }
}
