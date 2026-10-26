<?php

namespace App\Http\Resources;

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
            'email_verified_at' => $this->email_verified_at,

            // relationship
            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'client' => $this->whenLoaded('client', fn () => new ClientResource($this->client)),
            'permissions' => $this->whenLoaded('permissions', fn () => PermissionResource::collection($this->permissions)),
            'roles' => $this->whenLoaded('roles', fn () => RoleResource::collection($this->roles)),
        ];
    }
}
