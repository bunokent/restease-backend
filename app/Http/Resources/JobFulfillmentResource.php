<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobFulfillmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fulfillment_number' => $this->fulfillment_number,
            'job_request_id' => $this->job_request_id,
            'service_description' => $this->service_description,
            'provider_type' => $this->provider_type,
            'provider_employee_id' => $this->provider_employee_id,
            'provider_employee' => $this->whenLoaded('providerEmployee', function () {
                $emp = $this->providerEmployee;
                if (! $emp) {
                    return null;
                }

                return [
                    'id' => $emp->id,
                    'f_name' => $emp->f_name,
                    'l_name' => $emp->l_name,
                    'm_name' => $emp->m_name,
                ];
            }),
            'service_provider' => $this->service_provider,
            'provider_contact' => $this->provider_contact,
            'service_date' => optional($this->service_date)->toDateString(),
            'quantity' => (int) $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'estimated_cost' => $this->estimated_cost !== null ? (float) $this->estimated_cost : null,
            'total_cost' => (float) $this->total_cost,
            'cost_adjustment_reason' => $this->cost_adjustment_reason,
            'cost_adjusted_by' => $this->cost_adjusted_by,
            'status' => $this->status,
            'remarks' => $this->remarks,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
            'mode_of_payment' => $this->mode_of_payment,
            'price' => $this->total_cost !== null ? (float) $this->total_cost : (float) ($this->price ?? 0),
            'proofs' => JobFulfillmentProofResource::collection($this->whenLoaded('proofs')),
        ];
    }
}
