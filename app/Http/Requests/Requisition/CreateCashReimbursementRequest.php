<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCashReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'expense_category' => ['required', 'string', 'max:100'],
            'expense_description' => ['required', 'string', 'max:2000'],
            'business_justification' => ['required', 'string', 'max:2000'],
            'reimbursement_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'expense_date.required' => 'The expense date is required.',
            'expense_date.before_or_equal' => 'The expense date may not be in the future.',
            'expense_category.required' => 'The expense category is required.',
            'expense_description.required' => 'The expense description is required.',
            'business_justification.required' => 'The business justification is required.',
            'reimbursement_amount.required' => 'The reimbursement amount is required.',
            'reimbursement_amount.min' => 'The reimbursement amount must be greater than zero.',
            'payment_method.in' => 'The selected payment method is invalid.',
            'receipt.mimes' => 'The receipt must be a PDF, JPG, JPEG, or PNG file.',
            'receipt.max' => 'The receipt may not be larger than 5MB.',
        ];
    }
}
