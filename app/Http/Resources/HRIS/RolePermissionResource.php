<?php

namespace App\Http\Resources\HRIS;

use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use Illuminate\Http\Request;

class RolePermissionResource extends RoleResource
{
    public function additionalFields(): array
    {
        return [
            'permissions' => $this->whenLoaded('permissions', fn() => PermissionResource::collection($this->permissions))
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
