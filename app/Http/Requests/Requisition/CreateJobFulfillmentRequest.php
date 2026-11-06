<?php

namespace App\Http\Requests\Requisition;

use App\Models\JobFulfillment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateJobFulfillmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'job_request_id' => ['required', 'uuid', 'exists:job_requests,id'],
            'service_description' => ['required', 'string', 'max:500'],
            'provider_type' => ['required', Rule::in([JobFulfillment::PROVIDER_IN_HOUSE, JobFulfillment::PROVIDER_THIRD_PARTY])],
            'provider_employee_id' => ['nullable', 'required_if:provider_type,internal', 'uuid', 'exists:employees,id'],
            'service_provider' => ['nullable', 'required_if:provider_type,external', 'string', 'max:255'],
            'provider_contact' => ['nullable', 'string', 'max:255'],
            'service_date' => ['nullable', 'date'],
            // Quantity / unit price are optional: the admin records the final
            // cost directly. Quantity defaults to 1 when omitted.
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_description.required' => 'The service description is required.',
            'provider_type.in' => 'The service provider type must be internal or external.',
            'provider_employee_id.required_if' => 'Please select an internal employee as the service provider.',
            'service_provider.required_if' => 'Please enter the external service provider name.',
            'quantity.min' => 'The quantity must be at least 1.',
            'total_cost.required' => 'The final cost is required.',
        ];
    }
}
