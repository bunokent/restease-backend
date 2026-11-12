<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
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
            'name' => $this->name,
            'type' => $this->type,
            'unit' => $this->unit,
            // Wake items are dispatched through wake equipment, so requesters
            // use this flag to keep them out of item-request dropdowns.
            'is_wake_item' => (bool) $this->is_wake_item,
            'created_at' => $this->created_at->toDateString(),

            // relationship
            'details' => $this->whenLoaded('details', fn () => ItemDetailResource::collection($this->details)),
        ];
    }
}
