<?php

namespace App\Http\Resources\Purchasing;

use App\Http\Resources\ItemDetailResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\SupplierItemResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\MissingValue;

class SupplierItemIndexResource extends ItemDetailResource
{
    public function additionalFields(): array
    {
        return [
            'item' => $this->whenLoaded('item', fn () => new ItemResource($this->item)),
            'supplier_item' => $this->whenLoaded('supplierItems', fn () => $this->supplierItems->isEmpty()
                ? new MissingValue : new SupplierItemResource($this->supplierItems[0])),
        ];
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge($this->baseFields(), $this->additionalFields());
    }
}
