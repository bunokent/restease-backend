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
            // The fulfillment always shares the job request's description —
            // there is a single description, owned by the request.
            'provider_type' => ['required', Rule::in([JobFulfillment::PROVIDER_IN_HOUSE, JobFulfillment::PROVIDER_THIRD_PARTY])],
            'provider_employee_id' => ['nullable', 'required_if:provider_type,'.JobFulfillment::PROVIDER_IN_HOUSE, 'uuid', 'exists:employees,id'],
            'service_provider' => ['nullable', 'required_if:provider_type,'.JobFulfillment::PROVIDER_THIRD_PARTY, 'string', 'max:255'],
            'provider_contact' => ['nullable', 'string', 'max:255'],
            'service_date' => ['nullable', 'date'],
            // Quantity / unit price are optional: the admin records the final
            // cost directly. Quantity defaults to 1 when omitted. The agreed
            // cost is the total cost, so it is not a separate input.
            'quantity' => ['nullable', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'provider_type.in' => 'The service provider type must be in-house or third-party.',
            'provider_employee_id.required_if' => 'Please select an in-house employee as the service provider.',
            'service_provider.required_if' => 'Please enter the third-party service provider name.',
            'quantity.min' => 'The quantity must be at least 1.',
            'total_cost.required' => 'The agreed cost is required.',
        ];
    }
}
