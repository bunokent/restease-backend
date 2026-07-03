<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionResource extends JsonResource
{
    public function baseFields(): array
    {
        return  [
            'id' => $this->id,
            'name' => ucwords(str_replace('.', ' ', $this->name))
        ];
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->baseFields();
    }
}
