<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_id',
    'embalmer_id',
    'embalming_status',
    'completed_at',
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'place_of_death',
    'civil_status',
    'religion',
    'nationality',
    'occupation',
    'name_of_father',
    'mother_maid_name',
    'informant_name',
    'relationship',
    'phone_number',
])]
#[WithoutTimestamps]
class DeceasedProfile extends Model
{
    use HasUuids;

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function embalmer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'embalmer_id');
    }

    public function bodyRetrievals(): HasMany
    {
        return $this->hasMany(BodyRetrievalRecord::class);
    }

    /**
     * The case filed for this deceased. A profile can back several cases
     * (one per package), so this is the most recent one.
     */
    public function funeralCases(): HasMany
    {
        return $this->hasMany(FuneralCase::class);
    }

    /**
     * Profiles assigned to the given embalmer employee.
     */
    public function scopeAssignedTo($query, string $employeeId)
    {
        return $query->where('embalmer_id', $employeeId);
    }

    /**
     * Profiles with no embalmer assigned yet.
     */
    public function scopeUnassigned($query)
    {
        return $query->whereNull('embalmer_id');
    }

    /**
     * Profiles whose embalming is already completed (re-assignment blocked).
     */
    public function scopeCompleted($query)
    {
        return $query->where('embalming_status', 'completed');
    }

    /**
     * Profiles whose embalming is still pending.
     */
    public function scopePending($query)
    {
        return $query->where('embalming_status', 'pending');
    }
}
