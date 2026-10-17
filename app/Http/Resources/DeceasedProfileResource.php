<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeceasedProfileResource extends JsonResource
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
            'client_id' => $this->client_id,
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
            'phone_number' => $this->phone_number
                ? phone($this->phone_number, 'PH')->formatNational()
                : null,

            // relationship
            'client' => $this->whenLoaded('client', fn () => new ClientResource($this->client)),
        ];
    }
}
