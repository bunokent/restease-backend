<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BodyRetrievalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'deceased_profile_id' => $this->deceased_profile_id,
            'hospital_or_morgue' => $this->hospital_or_morgue,
            'driver_id' => $this->driver_id,
            'retrieved_at' => $this->retrieved_at?->toIso8601String(),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'death_certificate_received' => (bool) $this->death_certificate_received,
            'death_certificate_received_at' => $this->death_certificate_received_at?->toIso8601String(),
            'has_certificate' => ! empty($this->death_certificate_path),
            'created_by' => $this->created_by,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            // True once the record has been used to file a funeral case.
            'has_case' => $this->whenLoaded(
                'funeralCase',
                fn () => $this->funeralCase !== null
            ),

            // relationships
            'deceased_profile' => $this->whenLoaded(
                'deceasedProfile',
                fn () => new DeceasedProfileResource($this->deceasedProfile)
            ),
            'funeral_case' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase ? [
                'id' => $this->funeralCase->id,
                'case_number' => $this->funeralCase->case_number,
                'status' => $this->funeralCase->status,
            ] : null),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                'id' => $this->driver->id,
                'f_name' => $this->driver->f_name,
                'l_name' => $this->driver->l_name,
                'contact_number' => $this->driver->contact_number,
            ] : null),
            'created_by_employee' => $this->whenLoaded('createdBy', fn () => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'f_name' => $this->createdBy->f_name,
                'l_name' => $this->createdBy->l_name,
            ] : null),
        ];
    }
}
