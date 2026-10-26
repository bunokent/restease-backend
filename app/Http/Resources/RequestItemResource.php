<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'request_id' => $this->request_id,
            'item_detail_id' => $this->item_detail_id,
            'casket_request_id' => $this->casket_request_id,
            'job_order' => $this->job_order,
            'quantity' => $this->quantity,
            'status' => $this->status,
            'reason' => $this->reason,
            'needed_at' => $this->needed_at,
            'created_at' => $this->created_at,
            'image_path' => $this->image_path,
            'image_url' => $this->image_url,

            'item' => $this->whenLoaded(
                'itemDetail',
                fn () => new ItemDetailResource($this->itemDetail)
            ),

            // Update history
            'updates' => RequestItemUpdateResource::collection(
                $this->whenLoaded('requestItemUpdates')
            ),
        ];
    }
}
