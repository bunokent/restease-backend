<?php

namespace App\Http\Requests\Requisition;

use App\Models\JobFulfillment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateJobRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'job_type' => ['required', 'string', 'max:255'],
            'emp_role' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'disapproved', 'completed'])],
            'needed_at' => ['nullable', 'date', 'after_or_equal:today'],
            // A cremation request processes a specific case, so the case is
            // mandatory whenever the job type is Cremation.
            'funeral_case_id' => [
                'nullable',
                'uuid',
                'exists:funeral_cases,id',
                Rule::requiredIf(fn () => strcasecmp((string) $this->input('job_type'), 'Cremation') === 0),
            ],
            // Admins record the fulfillment together with the request. The
            // request starts as in_progress and needs no separate approval.
            'fulfillment' => ['nullable', 'array'],
            'fulfillment.service_description' => ['required_with:fulfillment', 'string', 'max:500'],
            'fulfillment.provider_type' => [
                'required_with:fulfillment',
                Rule::in([JobFulfillment::PROVIDER_IN_HOUSE, JobFulfillment::PROVIDER_THIRD_PARTY]),
            ],
            'fulfillment.provider_employee_id' => ['nullable', 'required_if:fulfillment.provider_type,'.JobFulfillment::PROVIDER_IN_HOUSE, 'uuid', 'exists:employees,id'],
            'fulfillment.service_provider' => ['nullable', 'required_if:fulfillment.provider_type,'.JobFulfillment::PROVIDER_THIRD_PARTY, 'string', 'max:255'],
            'fulfillment.provider_contact' => ['nullable', 'string', 'max:255'],
            'fulfillment.service_date' => ['nullable', 'date'],
            'fulfillment.estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'fulfillment.total_cost' => ['required_with:fulfillment', 'numeric', 'min:0'],
            'fulfillment.remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.required' => 'The employee ID is required.',
            'employee_id.uuid' => 'The employee ID must be a valid UUID.',
            'employee_id.exists' => 'The selected employee does not exist.',
            'job_type.required' => 'The job type is required.',
            'job_type.string' => 'The job type must be a valid text.',
            'description.required' => 'The description is required.',
            'status.in' => 'The status must be pending, approved, disapproved, or completed.',
            'needed_at.date' => 'The urgency must be a valid date.',
            'needed_at.after_or_equal' => 'The needed date must be today or later.',
            'funeral_case_id.required' => 'Please select the case this cremation request is for.',
            'funeral_case_id.exists' => 'The selected case could not be found.',
            'fulfillment.service_description.required_with' => 'The fulfillment service description is required.',
            'fulfillment.provider_type.required_with' => 'The service provider type is required.',
            'fulfillment.provider_employee_id.required_if' => 'Please select an in-house employee as the service provider.',
            'fulfillment.service_provider.required_if' => 'Please enter the third-party service provider name.',
            'fulfillment.total_cost.required_with' => 'The final cost is required.',
        ];
    }
}
