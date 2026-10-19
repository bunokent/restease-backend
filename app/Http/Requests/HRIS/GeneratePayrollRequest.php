<?php

namespace App\Http\Requests\HRIS;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GeneratePayrollRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->whereIn('name', RoleName::payrollRoles())],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'role_id.exists' => 'The selected role is not eligible for task-based payroll.',
            'start_date.required' => 'The period start date is required.',
            'end_date.required' => 'The period end date is required.',
            'end_date.after_or_equal' => 'The period end date must be on or after its start date.',
        ];
    }
}
