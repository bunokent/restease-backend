<?php

namespace App\Http\Requests\HRIS;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePayrollDeductionsRequest extends FormRequest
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
     * An empty list is valid — it clears every deduction from the payroll.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'deductions' => ['present', 'array'],
            'deductions.*.id' => ['sometimes', 'nullable', 'uuid'],
            'deductions.*.name' => ['required', 'string', 'max:255'],
            'deductions.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * Friendlier attribute names for the nested rows.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'deductions.*.name' => 'name',
            'deductions.*.amount' => 'amount',
        ];
    }
}
