<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\EmployeeResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserInfoResource extends UserResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function additionalFields(): array
    {
        return [
            'employee' => $this->whenLoaded('employee', fn() => new EmployeeResource($this->employee))
        ];
    }

    public function toArray(Request $request): array
    {
        return array_merge(
            $this->baseFields(),
            $this->additionalFields()
        );
    }
}
