<?php

namespace App\Http\Requests\RequisitionRequests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateJobRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['sometimes', 'uuid', 'exists:employees,id'],
            'job_type_id' => ['sometimes', 'integer', 'exists:job_types,id'],
            'description' => ['sometimes', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'disapproved', 'completed'])],
            'urgency' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.uuid' => 'The employee ID must be a valid UUID.',
            'employee_id.exists' => 'The selected employee does not exist.',
            'job_type_id.exists' => 'The selected job type does not exist.',
            'description.max' => 'The description may not be greater than 1000 characters.',
            'status.in' => 'The status must be pending, approved, disapproved, or completed.',
            'urgency.date' => 'The urgency must be a valid date.',
        ];
    }
}
