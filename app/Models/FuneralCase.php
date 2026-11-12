<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[Fillable([
    'deceased_profile_id',
    'body_retrieval_record_id',
    'job_request_id',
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
     * The job request raised for this case, when one is linked — e.g. the
     * "Cremation" request that processes the case's cremation service.
     */
    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class);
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
     * The current interment assignment for this case (latest record), if a
     * driver and vehicle have been assigned to deliver the deceased to the
     * interment place.
     */
    public function intermentAssignment(): HasOne
    {
        return $this->hasOne(IntermentAssignment::class)->latestOfMany();
    }

    /**
     * All interment assignments for this case, including refused/failed
     * history, newest first.
     */
    public function intermentAssignments(): HasMany
    {
        return $this->hasMany(IntermentAssignment::class)->latest();
    }

    public function additionalExpenses(): HasMany
    {
        return $this->hasMany(AdditionalExpense::class);
    }

    /**
     * Enforce the cremation-expense gate:
     * when a cremation case's package does not include cremation, at least
     * one cremation additional expense must be recorded before the case
     * can be approved or completed.
     *
     * Never infers "cremation included" from casket_id being null — uses
     * the explicit includes_cremation flag snapshotted on the client
     * package (falling back to the service package).
     */
    public function assertCremationExpenseSatisfied(): void
    {
        if ($this->interment_type !== 'cremation') {
            return;
        }

        $package = $this->clientPackage?->load('servicePackage');

        $includesCremation = $package?->includes_cremation
            ?? ($package?->servicePackage?->includes_cremation ?? false);

        if ($includesCremation) {
            return;
        }

        $hasCremationExpense = $this->additionalExpenses()
            ->where('type', 'cremation')
            ->exists();

        if (! $hasCremationExpense) {
            throw ValidationException::withMessages([
                'additional_expense' => 'A cremation additional expense must be recorded before this cremation case can be '
                    .'approved or completed. The selected package does not include cremation.',
            ]);
        }
    }
}
