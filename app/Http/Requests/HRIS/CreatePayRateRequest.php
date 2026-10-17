<?php

namespace App\Http\Requests\HRIS;

use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePayRateRequest extends FormRequest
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
            'day_rate' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'night_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }

    public function messages(): array
    {
        return [
            'role_id.exists' => 'The selected role is not eligible for task-based payroll.',
            'day_rate.required' => 'The day rate field is required.',
            'effective_from.required' => 'The effective from field is required.',
            'effective_to.after_or_equal' => 'The effective to date must be on or after the effective from date.',
        ];
    }
}
