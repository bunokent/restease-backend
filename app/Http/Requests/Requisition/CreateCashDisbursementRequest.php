<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCashDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'max:255'],
            'expense_category' => ['required', 'string', 'max:100'],
            'requested_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'required_disbursement_date' => ['required', 'date', 'after_or_equal:today'],
            // Cash disbursement requests are released in cash only.
            'payment_method' => ['required', Rule::in(['cash'])],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'purpose.required' => 'The purpose is required.',
            'expense_category.required' => 'The expense category is required.',
            'requested_amount.required' => 'The requested amount is required.',
            'requested_amount.min' => 'The requested amount must be greater than zero.',
            'required_disbursement_date.required' => 'The required disbursement date is required.',
            'required_disbursement_date.after_or_equal' => 'The required disbursement date must be today or later.',
            'payment_method.in' => 'The selected payment method is invalid.',
            'supporting_document.mimes' => 'The supporting document must be a PDF, JPG, JPEG, or PNG file.',
            'supporting_document.max' => 'The supporting document may not be larger than 5MB.',
        ];
    }
}
