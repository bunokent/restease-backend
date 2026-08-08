<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestItemResource extends JsonResource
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
            'request_id' => $this->request_id,
            'item_detail_id' => $this->item_detail_id,
            'edited_by' => $this->edited_by,
            'status' => $this->status,
            'reason' => $this->reason,
            'quantity' => $this->quantity,
            'needed_at' => $this->needed_at,
            'created_at' => $this->created_at,

            // relationship
            'item_detail' => $this->whenLoaded('itemDetail', fn () => new ItemDetailResource($this->itemDetail)),
            'request' => $this->whenLoaded('request', fn () => new RequestResource($this->request)),
        ];
    }
}
