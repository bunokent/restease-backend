<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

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
            'payment_reference_number' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_reimbursed_amount.required' => 'The actual reimbursed amount is required.',
            'paid_at.required' => 'The payment date is required.',
            'payment_reference_number.required' => 'A payment reference number is required.',
        ];
    }
}
