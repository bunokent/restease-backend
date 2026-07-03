<?php

namespace App\Http\Resources\HRIS;

use App\Http\Resources\EmployeeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmpProfileResource extends EmployeeResource
{
    public function additionalFields(): array
    {
        return [
            'user' => $this->whenLoaded('user', function() {
                return [
                    'email' => $this->user->email,
                    'email_verified_at' => $this->user->email_verified_at
                ];
            })
        ];
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(
            $this->baseFields(),
            $this->additionalFields()
        );
    }
}
