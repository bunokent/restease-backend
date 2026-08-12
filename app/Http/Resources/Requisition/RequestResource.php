<?php

namespace App\Http\Resources\Requisition;

use App\Http\Resources\EmployeeResource;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RequestResource extends JsonResource
{
    public function baseFields(): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id ?? null,
            'request_number' => $this->request_number,
            'status' => $this->status,
            'created_at' => Carbon::parse($this->created_at)->toDateString(),
        ];
    }

    public function toArray(Request $request): array
    {
        return array_merge(
            $this->baseFields(),
            [
                'employee' => new EmployeeResource(
                    $this->whenLoaded('employee')
                ),
                'request_items' => RequestItemResource::collection(
                    $this->whenLoaded('requestItems')
                ),
            ]
        );
    }
}
