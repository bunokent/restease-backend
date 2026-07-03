<?php

namespace App\Http\Resources\HRIS;

use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use Illuminate\Http\Request;
use App\Http\Resources\EmployeeResource;

class EmpRolePermissionResource extends EmployeeResource
{
    public function additionalFields(): array
    {
        return [
            'user' => $this->whenLoaded('user', function() {
               return [
                   'id' => $this->user->id,
                   'permissions' => PermissionResource::collection($this->user->permissions)
               ];
            }),
            'roles' => RoleResource::collection($this->whenLoaded('roles'))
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
