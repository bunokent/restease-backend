<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Throwable;

class DeceasedProfileResource extends JsonResource
{
    /**
     * Format a PH number for display without letting an invalid stored value
     * break the whole response. Older profiles (and inline case creation)
     * may hold free-form numbers that libphonenumber cannot parse.
     */
    private function formatPhoneNumber(?string $number): ?string
    {
        if (blank($number)) {
            return null;
        }

        $number = trim($number);

        try {
            return phone($number, 'PH')->formatNational();
        } catch (Throwable) {
            return $number;
        }
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'embalmer_id' => $this->embalmer_id,
            'embalming_status' => $this->embalming_status,
            'completed_at' => $this->completed_at
                ? Carbon::parse($this->completed_at)->toIso8601String()
                : null,
            'f_name' => $this->f_name,
            'l_name' => $this->l_name,
            'm_name' => $this->m_name,
            'sex' => $this->sex,
            'dob' => $this->dob,
            'place_of_death' => $this->place_of_death,
            'civil_status' => $this->civil_status,
            'religion' => $this->religion,
            'nationality' => $this->nationality,
            'occupation' => $this->occupation,
            'name_of_father' => $this->name_of_father,
            'mother_maid_name' => $this->mother_maid_name,
            'informant_name' => $this->informant_name,
            'relationship' => $this->relationship,
            'phone_number' => $this->formatPhoneNumber($this->phone_number),

            // relationships
            'embalmer' => $this->whenLoaded('embalmer', fn () => [
                'id' => $this->embalmer->id,
                'f_name' => $this->embalmer->f_name,
                'l_name' => $this->embalmer->l_name,
                'contact_number' => $this->embalmer->contact_number,
            ]),
            'arrived_at' => $this->whenLoaded('bodyRetrievals', fn () => $this->body_retrievals_max_arrived_at ?? ($this->bodyRetrievals->sortByDesc('arrived_at')->first()?->arrived_at?->toIso8601String())
            ),
            'client' => $this->whenLoaded('client', fn () => new ClientResource($this->client)),
        ];
    }
}
