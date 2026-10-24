<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RecordPurchasePaymentRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount_paid' => [
                'required',
                'numeric',
                'min:0.01',
            ],
            'payment_method' => [
                'required',
                'string',
                'in:cash,cheque,check',
            ],
            'reference_number' => [
                'required_if:payment_method,cash',
                'nullable',
                'string',
                'max:255',
            ],
            'bank_name' => [
                'required_if:payment_method,cheque,check',
                'nullable',
                'string',
                'max:255',
            ],
            'check_number' => [
                'required_if:payment_method,cheque,check',
                'nullable',
                'string',
                'max:100',
            ],
            'check_date' => [
                'required_if:payment_method,cheque,check',
                'nullable',
                'date',
            ],
            'notes' => [
                'nullable',
                'string',
            ],
            'paid_at' => [
                'required',
                'date',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'amount_paid.required' => 'The amount paid is required.',
            'amount_paid.numeric' => 'The amount paid must be a valid number.',
            'amount_paid.min' => 'The amount paid must be at least 0.01.',
            'payment_method.required' => 'The payment method is required.',
            'payment_method.in' => 'The payment method must be cash or cheque.',
            'reference_number.required_if' => 'The reference number is required for cash payments.',
            'bank_name.required_if' => 'The bank name is required for cheque payments.',
            'check_number.required_if' => 'The check number is required for cheque payments.',
            'check_date.required_if' => 'The check date is required for cheque payments.',
            'paid_at.required' => 'The payment date is required.',
        ];
    }
}
