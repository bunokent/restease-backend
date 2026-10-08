<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransportDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transport_id' => $this->transport_id,
            'request_item_id' => $this->request_item_id,
            'item_name' => $this->item_name,
            'item_unit' => $this->item_unit,
            'quantity' => (float) $this->quantity,
            'quantity_received' => (float) ($this->quantity_received ?? 0),
            'notes' => $this->notes,

            //  Inventory item ID — for linking back to inventory detail page
            'item_id' => $this->requestItem?->itemDetail?->item?->id,
            'item_detail_id' => $this->requestItem?->itemDetail?->id,
            'item_type' => $this->requestItem?->itemDetail?->item?->type,
            'item_description' => $this->requestItem?->itemDetail?->description,
        ];
    }
}
