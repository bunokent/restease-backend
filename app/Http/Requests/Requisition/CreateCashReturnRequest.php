<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Issue a cash return against a disbursement: the unused cash handed back.
 */
class CreateCashReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'returned_at' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'The amount to return is required.',
            'amount.min' => 'The amount to return must be greater than zero.',
            'returned_at.required' => 'The return date is required.',
        ];
    }
}
