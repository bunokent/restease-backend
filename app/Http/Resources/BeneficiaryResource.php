<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BeneficiaryResource extends JsonResource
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
            'name' => ucwords($this->name),
            'beneficiary_birthdate' => Carbon::parse($this->beneficiary_birthdate)->format('F j, Y'),
            'beneficiary_relationship' => ucfirst($this->beneficiary_relationship),
            'age' => Carbon::parse($this->beneficiary_birthdate)->age,
            'status' => $this->status,
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),
        ];
    }
}
