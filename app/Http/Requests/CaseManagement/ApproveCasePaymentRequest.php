<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApproveCasePaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules.
     */
    public function rules(): array
    {
        return [
            'payment_method' => [
                'required',
                'string',
                Rule::in([
                    'cash',
                    'gcash',
                    'bank_transfer',
                    'card',
                    'check',
                ]),
            ],

            'notes' => [
                'nullable',
                'string',
                'max:1000',
            ],

            /*
             * GCash / Bank Transfer / Check
             */
            'account_name' => [
                'required_if:payment_method,gcash,bank_transfer,check',
                'nullable',
                'string',
                'max:255',
            ],

            /*
             * GCash / Bank Transfer / Card
             */
            'reference_number' => [
                'required_if:payment_method,gcash,bank_transfer,card',
                'nullable',
                'string',
                'max:255',
            ],

            /*
             * Bank Transfer / Check
             */
            'bank_name' => [
                'required_if:payment_method,bank_transfer,check',
                'nullable',
                'string',
                'max:255',
            ],

            /*
             * Card
             */
            'card_type' => [
                'required_if:payment_method,card',
                'nullable',
                'string',
                'in:visa,mastercard,jcb,other',
            ],

            /*
             * Check
             */
            'check_number' => [
                'required_if:payment_method,check',
                'nullable',
                'string',
                'max:100',
            ],

            'check_date' => [
                'required_if:payment_method,check',
                'nullable',
                'date',
            ],
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'account_name.required_if' => 'The account name is required for this payment method.',

            'reference_number.required_if' => 'The reference number is required for this payment method.',

            'bank_name.required_if' => 'The bank name is required for this payment method.',

            'card_type.required_if' => 'The card type is required for card payments.',

            'check_number.required_if' => 'The check number is required for check payments.',

            'check_date.required_if' => 'The check date is required for check payments.',
        ];
    }
}
