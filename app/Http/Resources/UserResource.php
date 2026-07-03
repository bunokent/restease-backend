<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function baseFields(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'active_role' => $this->active_role,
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
