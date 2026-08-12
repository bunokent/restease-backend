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
            'employee_id' => $this->employee_id,
            'item_id' => $this->item_id,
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
        return $this->baseFields();
    }
}
