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
            'job_type_id' => $this->job_type_id,
            'job_type' => $this->whenLoaded('jobType', function () {
                return [
                    'id' => $this->jobType->id,
                    'name' => $this->jobType->name,
                ];
            }),
            'emp_role' => $this->emp_role,
            'description' => $this->description,
            'status' => $this->status,
            'needed_at' => $this->needed_at,
            'created_at' => $this->created_at,
        ];
    }
}
