<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestItemUpdateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'request_item_id' => $this->request_item_id,
            'edited_by' => $this->edited_by,
            'item_detail_id' => $this->item_detail_id,
            'quantity' => $this->quantity,
            'status' => $this->status,
            'reason' => $this->reason,
            'needed_at' => $this->needed_at,
            'created_at' => $this->created_at,
            'image_path' => $this->image_path,

            // Nested detail description (used by the history timeline)
            'item_detail_description' => $this->whenLoaded(
                'itemDetail',
                fn () => $this->itemDetail->description
            ),
        ];
    }
}
