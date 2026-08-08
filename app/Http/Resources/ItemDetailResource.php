<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemDetailResource extends JsonResource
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
            'item_id' => $this->item_id,
            'description' => $this->description,

            // relationship
            'item' => $this->whenLoaded('item', fn () => new ItemResource($this->item)),
            'suppliers' => $this->whenLoaded('suppliers', fn () => SupplierResource::collection($this->suppliers)),
            'supplier_items' => $this->whenLoaded('supplierItems', fn () => SupplierItemResource::collection($this->supplierItems)),

            // pivot
            'supplier_item' => $this->whenPivotLoaded('supplier_items', fn () => new SupplierItemResource($this->pivot)),
        ];
    }
}
