<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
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
            'user_id' => $this->user_id,
            'code' => $this->code,
            'f_name' => $this->f_name,
            'l_name' => $this->l_name,
            'm_name' => $this->m_name,
            'sex' => $this->sex,
            'dob' => $this->dob->toDateString(),
            'civil_status' => $this->civil_status,
            'contact_number' => phone($this->contact_number, 'PH')->formatNational(),
            'status' => $this->status,
            'employment_status' => $this->employment_status,
            'address' => $this->address,

            // relationship
            'user' => $this->whenLoaded('user', fn () => new UserResource($this->user)),
            'educational_background' => $this->whenLoaded('educationalBackground', fn () => $this->educationalBackground),
            'certificates' => $this->whenLoaded('certificates', $this->certificates),
            'licenses' => $this->whenLoaded('licenses', $this->licenses),
        ];
    }
}
