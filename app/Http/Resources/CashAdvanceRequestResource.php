<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashAdvanceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'advance_number' => $this->advance_number,
            'employee_id' => $this->employee_id,
            'advance_amount' => (float) $this->advance_amount,
            'required_date' => optional($this->required_date)->toDateString(),
            'payment_method' => $this->payment_method,
            'status' => $this->status,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'return_reason' => $this->return_reason,
            'returned_at' => $this->returned_at,
            'actual_released_amount' => $this->actual_released_amount !== null
                ? (float) $this->actual_released_amount
                : null,
            'released_at' => optional($this->released_at)->toDateString(),
            'actual_payment_method' => $this->actual_payment_method,
            'reference_number' => $this->reference_number,
            'form_generated_at' => $this->form_generated_at,
            'awaiting_signature_at' => $this->awaiting_signature_at,
            'signed_at' => $this->signed_at,
            'completed_at' => $this->completed_at,
            'payment_status' => $this->payment_status,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => new EmployeeResource($this->reviewedBy)),
            'form_generated_by' => $this->whenLoaded('formGeneratedBy', fn () => new EmployeeResource($this->formGeneratedBy)),
            'completed_by' => $this->whenLoaded('completedBy', fn () => new EmployeeResource($this->completedBy)),

            // History trail — visible to the admin / HR and the requester.
            'updates' => CashRequestUpdateResource::collection(
                $this->whenLoaded('updates')
            ),
        ];
    }
}
