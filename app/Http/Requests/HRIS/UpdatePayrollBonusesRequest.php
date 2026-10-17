<?php

namespace App\Http\Requests\HRIS;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePayrollBonusesRequest extends FormRequest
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
     * An empty list is valid — it clears every bonus from the payroll.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bonuses' => ['present', 'array'],
            'bonuses.*.id' => ['sometimes', 'nullable', 'uuid'],
            'bonuses.*.note' => ['required', 'string', 'max:255'],
            'bonuses.*.amount' => ['required', 'numeric', 'gt:0'],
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
            'bonuses.*.note' => 'note',
            'bonuses.*.amount' => 'amount',
        ];
    }
}
