<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'job_fulfillment_id',
    'file_path',
    'file_url',
    'original_name',
    'uploaded_by',
])]
#[WithoutTimestamps]
class JobFulfillmentProof extends Model
{
    use HasUuids;

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(JobFulfillment::class, 'job_fulfillment_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'uploaded_by');
    }
}
