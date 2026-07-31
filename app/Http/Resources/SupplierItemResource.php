<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierItemResource extends JsonResource
{
    public function baseFields(): array
    {
        return [
            'id' => $this->id,
            'item_detail_id' => $this->item_detail_id,
            'supplier_id' => $this->supplier_id,
            'price' => $this->price,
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
