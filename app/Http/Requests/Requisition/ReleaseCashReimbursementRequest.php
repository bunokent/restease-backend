<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReleaseCashReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actual_reimbursed_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'paid_at' => ['required', 'date'],
            'actual_payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'payment_reference_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_reimbursed_amount.required' => 'The actual reimbursed amount is required.',
            'paid_at.required' => 'The payment date is required.',
            'actual_payment_method.in' => 'The selected payment method is invalid.',
        ];
    }
}
