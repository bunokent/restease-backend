<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReleaseCashDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actual_disbursed_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'disbursed_at' => ['required', 'date'],
            'actual_payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'reference_number' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_disbursed_amount.required' => 'The actual disbursed amount is required.',
            'disbursed_at.required' => 'The disbursement date is required.',
            'actual_payment_method.in' => 'The selected payment method is invalid.',
            'reference_number.required' => 'A payment reference number is required.',
        ];
    }
}
