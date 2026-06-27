<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\UseResource;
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
            'code' => $this->code,
            'user_id' => $this->user_id,
            'f_name' => ucwords($this->f_name),
            'l_name' => ucfirst($this->l_name),
            'm_name' => ucfirst($this->m_name),
            'sex' => ucfirst($this->sex),
            'dob' => date_format(Carbon::parse($this->dob), 'F j, Y'),
            'civil_status' => ucwords($this->civil_status),
            'contact_number' => phone($this->contact_number, 'PH')->formatNational(),
            'status' => ucfirst($this->status),
            'employment_status' => ucfirst($this->employment_status),
            'address' => ucwords($this->address, ', '),

            'user' => new UserResource($this->whenLoaded('user')),
        ];
    }
}
