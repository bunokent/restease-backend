<?php

namespace App\Http\Resources;

use App\Enums\RoleName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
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
            'name' => match ($this->name) {
                RoleName::HRPersonnel->value => 'HR Personnel',
                default => ucwords(str_replace('_', ' ', $this->name))
            },

            // relationship
            'permissions' => $this->whenLoaded('permissions', fn () => PermissionResource::collection($this->permissions)),
            'employees' => $this->whenLoaded('employees', fn () => PermissionResource::collection($this->employees)),
        ];
    }
}
