<?php

namespace App\Http\Requests\Requisition;

use App\Models\JobFulfillment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateJobFulfillmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_description' => ['sometimes', 'string', 'max:500'],
            'provider_type' => ['sometimes', Rule::in([JobFulfillment::PROVIDER_INTERNAL, JobFulfillment::PROVIDER_EXTERNAL])],
            'provider_employee_id' => ['nullable', 'required_if:provider_type,internal', 'uuid', 'exists:employees,id'],
            'service_provider' => ['nullable', 'required_if:provider_type,external', 'string', 'max:255'],
            'provider_contact' => ['nullable', 'string', 'max:255'],
            'service_date' => ['nullable', 'date'],
            'quantity' => ['sometimes', 'integer', 'min:1'],
            'unit_price' => ['sometimes', 'numeric', 'min:0'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'total_cost' => ['sometimes', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'cost_adjustment_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $fulfillment = $this->route('jobFulfillment') ?? $this->route('id');

            if (! $fulfillment instanceof JobFulfillment) {
                $fulfillment = JobFulfillment::find($fulfillment);
            }

            if (! $fulfillment) {
                return;
            }

            $totalCostChanged = $this->has('total_cost')
                && (float) $this->input('total_cost') !== (float) $fulfillment->total_cost;

            $qtyChanged = $this->has('quantity')
                && (int) $this->input('quantity') !== (int) $fulfillment->quantity;

            $unitChanged = $this->has('unit_price')
                && (float) $this->input('unit_price') !== (float) $fulfillment->unit_price;

            if (($totalCostChanged || $qtyChanged || $unitChanged) && empty($this->input('cost_adjustment_reason'))) {
                $v->errors()->add('cost_adjustment_reason', 'A reason is required when updating the final cost.');
            }
        });
    }
}
