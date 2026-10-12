<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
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
            'email' => $this->email,
            'contact_person' => $this->contact_person,
            'contact_number' => $this->contact_number->formatNational(),
            'status' => $this->status,
            'address' => $this->address,
            'since' => $this->since,

            // relationship
            'supplier_items' => $this->whenLoaded('supplierItems', fn () => SupplierItemResource::collection($this->supplierItems)),
            'item_details' => $this->whenLoaded('itemDetails', fn () => ItemDetailResource::collection($this->itemDetails)),

            // pivot
            'supplier_item' => $this->whenPivotLoaded('supplier_items', fn () => new SupplierItemResource($this->pivot)),

            // additional count relationship
            'total_items' => $this->whenCounted('itemDetails', fn () => $this->item_details_count),
            'total_purchase_orders' => $this->whenCounted('purchaseOrders', fn () => $this->purchase_orders_count),
        ];
    }
}
