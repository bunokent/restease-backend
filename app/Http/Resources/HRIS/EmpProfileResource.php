<?php

namespace App\Http\Resources\HRIS;

use App\Http\Resources\EmployeeResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmpProfileResource extends EmployeeResource
{
    public function additionalFields(): array
    {
        return [
            'user' => $this->whenLoaded('user', fn() => new UserResource($this->user))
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
