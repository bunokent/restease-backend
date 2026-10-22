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

    public function bodyRetrievals(): HasMany
    {
        return $this->hasMany(BodyRetrievalRecord::class);
    }

    /**
     * Funeral cases filed under this profile. A profile only becomes
     * eligible for a body retrieval once it sits behind a case.
     */
    public function funeralCases(): HasMany
    {
        return $this->hasMany(FuneralCase::class);
    }
}
