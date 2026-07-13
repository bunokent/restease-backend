<?php

namespace App\Http\Resources\HRIS;

use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use App\Http\Resources\EmployeeResource;
use Illuminate\Http\Resources\MissingValue;

class EmpRoleResource extends EmployeeResource
{
    public function additionalFields(): array
    {
        return [
            'user' => $this->whenLoaded('user', function() {
               return array_merge(
                   (new UserResource($this->user))->resolve(),
                   [
                       'permissions' => $this->user->relationLoaded('permissions')
                       ? PermissionResource::collection($this->user->permissions) : new MissingValue()
                   ]
               );
            }),
            'roles' => $this->whenLoaded('roles', fn() => RoleResource::collection($this->roles))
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
