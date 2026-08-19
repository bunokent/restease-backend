<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicePackageResource extends JsonResource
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
            'casket_id' => $this->casket_id,
            'name' => ucwords($this->name),
            'description' => ucfirst($this->description),
            'terms' => ucfirst($this->terms),
            'payment_frequency' => ucfirst($this->payment_frequency),
            'price' => $this->price,
            'base_price' => $this->base_price,

            // relationship
            'inclusions' => $this->whenLoaded('inclusions', fn () => InclusionResource::collection($this->inclusions)),
        ];
    }
}
