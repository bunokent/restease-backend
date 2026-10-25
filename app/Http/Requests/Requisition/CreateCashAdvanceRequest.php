<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCashAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'advance_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'required_date' => ['required', 'date', 'after_or_equal:today'],
            'payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'advance_amount.required' => 'The advance amount is required.',
            'advance_amount.min' => 'The advance amount must be greater than zero.',
            'required_date.required' => 'The required date is required.',
            'required_date.after_or_equal' => 'The required date must be today or later.',
            'payment_method.in' => 'The selected payment method is invalid.',
        ];
    }
}
