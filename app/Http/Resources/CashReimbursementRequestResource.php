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
            'actual_reimbursed_amount' => $this->actual_reimbursed_amount !== null
                ? (float) $this->actual_reimbursed_amount
                : null,
            'paid_at' => optional($this->paid_at)->toDateString(),
            'payment_reference_number' => $this->payment_reference_number,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => new EmployeeResource($this->reviewedBy)),
        ];
    }
}
