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
            'notes' => $this->notes,
        ];
    }
}
