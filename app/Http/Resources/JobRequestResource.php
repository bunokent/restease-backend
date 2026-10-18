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
            'needed_at' => optional($this->needed_at)->toDateString(),
            'rejection_reason' => $this->rejection_reason,
            'remarks' => $this->remarks,
            'reviewed_at' => $this->reviewed_at,
            'submitted_at' => $this->submitted_at,
            'submission_remarks' => $this->submission_remarks,
            'correction_reason' => $this->correction_reason,
            'verified_at' => $this->verified_at,
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,

            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => new EmployeeResource($this->reviewedBy)),
            'verified_by' => $this->whenLoaded('verifiedBy', fn () => new EmployeeResource($this->verifiedBy)),
            'job_fulfillment' => $this->whenLoaded('jobFulfillment', function () {
                return JobFulfillmentResource::make($this->jobFulfillment);
            }),
        ];
    }
}
