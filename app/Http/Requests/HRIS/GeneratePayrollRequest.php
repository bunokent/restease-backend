<?php

namespace App\Http\Requests\HRIS;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Generates the draft payslips of every payroll role that has an active pay
 * rate over the given period.
 */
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
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.required' => 'The period start date is required.',
            'end_date.required' => 'The period end date is required.',
            'end_date.after_or_equal' => 'The period end date must be on or after its start date.',
            'start_date.before_or_equal' => 'The period start date cannot be in the future.',
            'end_date.before_or_equal' => 'The period end date cannot be in the future.',
        ];
    }
}
