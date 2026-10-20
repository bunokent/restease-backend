<?php

namespace App\Http\Requests\HRIS;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RefreshPayrollRequest extends FormRequest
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
            'role_name' => ['required', 'string', Rule::in(RoleName::payrollRoles())],
        ];
    }

    public function messages(): array
    {
        return [
            'role_name.required' => 'The role is required.',
            'role_name.string' => 'The role is invalid.',
            'role_name.in' => 'The selected role is not eligible for task-based payroll.',
        ];
    }
}
