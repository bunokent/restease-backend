<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientResource extends JsonResource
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
            'f_name' => ucwords($this->f_name),
            'l_name' => ucfirst($this->l_name),
            'm_name' => ucfirst($this->m_name),
            'sex' => ucfirst($this->sex),
            'dob' => date_format(Carbon::parse($this->dob), 'F j, Y'),
            'address' => ucfirst($this->address),
            'contact_number' => phone($this->contact_number, 'PH')->formatNational(),
            'civil_status' => ucfirst($this->civil_status),
            'status' => ucfirst($this->status),
        ];
    }
}
