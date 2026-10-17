<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCashReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['sometimes', 'date', 'before_or_equal:today'],
            'expense_category' => ['sometimes', 'string', 'max:100'],
            'expense_description' => ['sometimes', 'string', 'max:2000'],
            'business_justification' => ['sometimes', 'string', 'max:2000'],
            'reimbursement_amount' => ['sometimes', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'payment_method' => ['sometimes', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'remove_receipt' => ['sometimes', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'expense_date.before_or_equal' => 'The expense date may not be in the future.',
            'reimbursement_amount.min' => 'The reimbursement amount must be greater than zero.',
            'payment_method.in' => 'The selected payment method is invalid.',
            'receipt.mimes' => 'The receipt must be a PDF, JPG, JPEG, or PNG file.',
            'receipt.max' => 'The receipt may not be larger than 5MB.',
        ];
    }
}
