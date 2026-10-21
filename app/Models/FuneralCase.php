<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'deceased_profile_id',
    'client_package_id',
    'case_number',
    'wake_start_date',
    'address',
    'interment_date',
    'interment_time',
    'interment_place',
    'interment_type',
    'status',
    'notes',
])]
#[WithoutTimestamps]
class FuneralCase extends Model
{
    use HasUuids;

    public function deceasedProfile(): BelongsTo
    {
        return $this->belongsTo(DeceasedProfile::class);
    }

    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }

    /**
     * Reusable (Fixed) equipment currently associated with this case.
     */
    public function equipmentDispatches(): HasMany
    {
        return $this->hasMany(FuneralCaseEquipmentDispatch::class);
    }
}
