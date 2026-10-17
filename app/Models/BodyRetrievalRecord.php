<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'deceased_profile_id',
    'hospital_or_morgue',
    'driver_id',
    'retrieved_at',
    'arrived_at',
    'death_certificate_path',
    'death_certificate_received',
    'death_certificate_received_at',
    'created_by',
    'notes',
])]
class BodyRetrievalRecord extends Model
{
    use HasUuids;

    public function deceasedProfile(): BelongsTo
    {
        return $this->belongsTo(DeceasedProfile::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'driver_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    protected function casts(): array
    {
        return [
            'retrieved_at' => 'datetime',
            'arrived_at' => 'datetime',
            'death_certificate_received' => 'boolean',
            'death_certificate_received_at' => 'datetime',
        ];
    }
}
