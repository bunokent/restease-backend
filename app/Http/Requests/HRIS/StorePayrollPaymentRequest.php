<?php

namespace App\Http\Requests\HRIS;

use App\Enums\PayrollPaymentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayrollPaymentRequest extends FormRequest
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
            'type' => ['required', Rule::enum(PayrollPaymentType::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'paid_at' => ['sometimes', 'nullable', 'date'],

            // Cash
            'invoice_number' => ['required_if:type,'.PayrollPaymentType::Cash->value, 'nullable', 'string', 'max:255'],

            // Cheque
            'cheque_number' => ['required_if:type,'.PayrollPaymentType::Cheque->value, 'nullable', 'string', 'max:255'],
            'bank_name' => ['required_if:type,'.PayrollPaymentType::Cheque->value, 'nullable', 'string', 'max:255'],
            'account_number' => ['required_if:type,'.PayrollPaymentType::Cheque->value, 'nullable', 'string', 'max:255'],
            'cheque_date' => ['required_if:type,'.PayrollPaymentType::Cheque->value, 'nullable', 'date'],

            'remarks' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'The payment type field is required.',
            'amount.required' => 'The amount field is required.',
            'amount.gt' => 'The amount must be greater than zero.',
            'amount.decimal' => 'The amount must have at most 2 decimal places.',
            'invoice_number.required_if' => 'The invoice number is required for cash payments.',
            'cheque_number.required_if' => 'The cheque number is required for cheque payments.',
            'bank_name.required_if' => 'The bank name is required for cheque payments.',
            'account_number.required_if' => 'The account number is required for cheque payments.',
            'cheque_date.required_if' => 'The cheque date is required for cheque payments.',
        ];
    }
}
