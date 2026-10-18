<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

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
            'emp_role' => ['sometimes', 'string', 'max:255'],
            // Status transitions are owned by the dedicated workflow endpoints
            // (approve / reject / submit-proof / verify / return / cancel), so
            // this endpoint must never accept a status change.
            'status' => ['prohibited'],
            'needed_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.uuid' => 'The employee ID must be a valid UUID.',
            'employee_id.exists' => 'The selected employee does not exist.',
            'job_type_id.exists' => 'The selected job type does not exist.',
            'description.max' => 'The description may not be greater than 1000 characters.',
            'status.prohibited' => 'The status cannot be changed from this endpoint.',
            'needed_at.date' => 'The urgency must be a valid date.',
        ];
    }
}
