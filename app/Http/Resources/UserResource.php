<?php

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'email' => $this->email,
            'active_role' => $this->active_role,

            'employee' => $this->whenLoaded('employee'),
            'permissions' => new PermissionResource($this->whenLoaded('permissions')),
        ];
    }
}
