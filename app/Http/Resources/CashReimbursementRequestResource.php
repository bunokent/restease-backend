<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashReimbursementRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reimbursement_number' => $this->reimbursement_number,
            'employee_id' => $this->employee_id,
            'expense_date' => optional($this->expense_date)->toDateString(),
            'expense_category' => $this->expense_category,
            'expense_description' => $this->expense_description,
            'business_justification' => $this->business_justification,
            'reimbursement_amount' => (float) $this->reimbursement_amount,
            'payment_method' => $this->payment_method,
            'receipt_path' => $this->receipt_path,
            'receipt_url' => $this->receipt_url,
            'status' => $this->status,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'return_reason' => $this->return_reason,
            'returned_at' => $this->returned_at,
            'actual_reimbursed_amount' => $this->actual_reimbursed_amount !== null
                ? (float) $this->actual_reimbursed_amount
                : null,
            'paid_at' => optional($this->paid_at)->toDateString(),
            'actual_payment_method' => $this->actual_payment_method,
            'payment_reference_number' => $this->payment_reference_number,
            'form_generated_at' => $this->form_generated_at,
            'awaiting_signature_at' => $this->awaiting_signature_at,
            'signed_at' => $this->signed_at,
            'completed_at' => $this->completed_at,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => new EmployeeResource($this->reviewedBy)),
            'form_generated_by' => $this->whenLoaded('formGeneratedBy', fn () => new EmployeeResource($this->formGeneratedBy)),
            'completed_by' => $this->whenLoaded('completedBy', fn () => new EmployeeResource($this->completedBy)),

            // History trail — visible to the admin and the requester.
            'updates' => CashRequestUpdateResource::collection(
                $this->whenLoaded('updates')
            ),
        ];
    }
}
