<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'deceased_profile_id',
    'body_retrieval_record_id',
    'client_package_id',
    'chapel_id',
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

    /**
     * The retrieval record this case was filed from. A case always starts
     * from a recorded body retrieval, so this is the source of the
     * deceased profile attached to the case.
     */
    public function bodyRetrievalRecord(): BelongsTo
    {
        return $this->belongsTo(BodyRetrievalRecord::class);
    }

    public function clientPackage(): BelongsTo
    {
        return $this->belongsTo(ClientPackage::class);
    }

    /**
     * The chapel reserved for the wake, when the case uses one.
     */
    public function chapel(): BelongsTo
    {
        return $this->belongsTo(Chapel::class);
    }

    /**
     * Reusable (Fixed) equipment currently associated with this case.
     */
    public function equipmentDispatches(): HasMany
    {
        return $this->hasMany(FuneralCaseEquipmentDispatch::class);
    }

    /**
     * The interment assignment for this case, if a driver and vehicle
     * have been assigned to deliver the deceased to the interment place.
     */
    public function intermentAssignment(): HasOne
    {
        return $this->hasOne(IntermentAssignment::class);
     * Extra charges raised on the case beyond its service package.
     */
      }
    public function additionalExpenses(): HasMany
    {
        return $this->hasMany(AdditionalExpense::class);
    }
}
