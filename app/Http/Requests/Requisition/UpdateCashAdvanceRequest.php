<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCashAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'advance_amount' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'required_date' => ['sometimes', 'date', 'after_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'advance_amount.min' => 'The advance amount must be greater than zero.',
            'required_date.after_or_equal' => 'The required date must be today or later.',
        ];
    }
}
