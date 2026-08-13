<?php

namespace App\Http\Resources\Requisition;

use App\Http\Resources\ItemDetailResource;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestItemResource extends JsonResource
{
    public function baseFields(): array
    {
        return [
            'id' => $this->id,
            'request_id' => $this->request_id,
            'item_detail_id' => $this->item_detail_id,
            'quantity' => $this->quantity,
            'status' => $this->status,
            'reason' => $this->reason,
            'needed_at' => $this->needed_at,
            'created_at' => Carbon::parse($this->created_at)->toDateString(),
        ];
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(
            $this->baseFields(),
            [
                'item' => new ItemDetailResource(
                    $this->whenLoaded('itemDetail')
                ),
                'updates' => RequestItemUpdateResource::collection(
                    $this->whenLoaded('requestItemUpdates')
                ),
            ]
        );
    }
}
