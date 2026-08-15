<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', function () {
                return [
                    'id' => $this->employee->id,
                    'name' => $this->employee->name ?? null,
                    // Add other employee fields as needed
                ];
            }),
            'job_type_id' => $this->job_type_id,
            'job_type' => $this->whenLoaded('jobType', function () {
                return [
                    'id' => $this->jobType->id,
                    'name' => $this->jobType->name ?? null,
                    // Add other job type fields as needed
                ];
            }),
            'description' => $this->description,
            'status' => $this->status,
            'urgency' => $this->urgency,
            'created_at' => $this->created_at,
        ];
    }
}
