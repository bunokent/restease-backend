<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashDisbursementRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'request_number' => $this->request_number,
            'employee_id' => $this->employee_id,
            'purpose' => $this->purpose,
            'expense_category' => $this->expense_category,
            'requested_amount' => (float) $this->requested_amount,
            'required_disbursement_date' => optional($this->required_disbursement_date)->toDateString(),
            'payment_method' => $this->payment_method,
            'supporting_document_path' => $this->supporting_document_path,
            'supporting_document_url' => $this->supporting_document_url,
            'status' => $this->status,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'actual_disbursed_amount' => $this->actual_disbursed_amount !== null
                ? (float) $this->actual_disbursed_amount
                : null,
            'disbursed_at' => optional($this->disbursed_at)->toDateString(),
            'actual_payment_method' => $this->actual_payment_method,
            'reference_number' => $this->reference_number,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'employee' => $this->whenLoaded('employee', fn () => new EmployeeResource($this->employee)),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => new EmployeeResource($this->reviewedBy)),
        ];
    }
}
