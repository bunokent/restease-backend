<?php

namespace App\Http\Requests\Requisition;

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
        ];
    }
}
