<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stockCheck = $this->stockCheck();

        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'request_number' => $this->request_number,
            'emp_role' => $this->emp_role,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'earliest_needed_at' => $this->earliest_needed_at,

            // relationship
            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'request_items' => $this->whenLoaded('requestItems', fn () => $this->requestItems),

            // relationship count
            'request_items_count' => $this->whenCounted('requestItems', fn () => $this->request_items_count),
            'total_request_items' => $this->whenCounted('requestItems', fn () => $this->request_items_count),

            // dispatch
            'dispatchable' => $stockCheck['dispatchable'],   // bool
            'dispatch_reason' => $stockCheck['reason'],         // ?string — null when dispatchable
            'stock_check' => $stockCheck['items'],          // array of per-item lines
            'transports' => TransportResource::collection($this->whenLoaded('transports')),
        ];
    }
}
