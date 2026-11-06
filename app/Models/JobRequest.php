<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'employee_id',
    'job_type',
    'emp_role',
    'description',
    'needed_at',
    'status',
    'reviewed_by',
    'reviewed_at',
    'rejection_reason',
    'remarks',
    'submission_remarks',
    'correction_reason',
    'submitted_at',
    'verified_at',
    'verified_by',
])]
#[WithoutTimestamps]
class JobRequest extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'needed_at' => 'date',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'verified_by');
    }

    public function jobFulfillment(): HasOne
    {
        return $this->hasOne(JobFulfillment::class)->with(['proofs', 'providerEmployee', 'createdBy', 'costAdjustedBy']);
    }

    /**
     * The funeral case this request is linked to, when one is attached — used
     * by "Cremation" requests to process a specific case.
     */
    public function funeralCase(): HasOne
    {
        return $this->hasOne(FuneralCase::class, 'job_request_id');
    }
}
