<?php

namespace App\Http\Resources\Requisition;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestItemUpdateResource extends JsonResource
{
    public function baseFields(): array
    {
        return [
            'request_item_id' => $this->request_item_id,
            'edited_by' => $this->edited_by,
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
                'item_detail_description' => $this->whenLoaded('itemDetail', function () {
                    return $this->itemDetail->description ?? null;
                }),
            ]
        );
    }
}
