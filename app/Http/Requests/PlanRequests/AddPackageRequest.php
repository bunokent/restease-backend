<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddPackageRequest extends FormRequest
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
            'service_package_id' => ['required', 'exists:service_packages,id'],
            'payment_frequency' => ['required', Rule::in(['monthly', 'one_time_payment'])],
            'installment_term' => ['nullable', 'integer'],
            'service_start_date' => ['nullable', 'date'],
            'service_end_date' => ['nullable', 'date', 'after_or_equal:service_start_date'],

            // First payment is collected when the package is added. The
            // payment start date is set to today automatically.
            'initial_payment' => ['required', 'array'],
            'initial_payment.payment_method' => ['required', Rule::in(['gcash', 'credit_card', 'cash', 'bank_transfer'])],
            'initial_payment.reference_number' => ['nullable', 'string', 'max:255'],
            'initial_payment.notes' => ['nullable', 'string', 'max:500'],

            'beneficiary' => ['nullable', 'array'],
            'beneficiary.name' => ['required_with:beneficiary', 'string', 'max:255'],
            'beneficiary.beneficiary_birthdate' => ['required_with:beneficiary', 'date', 'before:today'],
            'beneficiary.beneficiary_relationship' => ['required_with:beneficiary', 'string', 'max:100'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            // Service package
            'service_package_id.required' => 'Please select a service package.',
            'service_package_id.integer' => 'The selected service package is invalid.',
            'service_package_id.exists' => 'The selected service package does not exist.',

            // Payment frequency
            'payment_frequency.required' => 'Please select a mode of payment.',
            'payment_frequency.in' => 'The selected mode of payment is not supported.',

            // Installment term
            'installment_term.integer' => 'Installment term must be a whole number.',
            'installment_term.min' => 'Installment term must be at least 1 year.',
            'installment_term.max' => 'Installment term cannot exceed 10 years.',
            'installment_term.required_if' => 'Please select an installment term.',

            // Initial payment (set to today / first installment on enrollment)
            'initial_payment.required' => 'Please provide the initial payment details.',
            'initial_payment.array' => 'Initial payment details are invalid.',
            'initial_payment.payment_method.required' => 'Please select a payment method.',
            'initial_payment.payment_method.in' => 'The selected payment method is not supported.',
            'initial_payment.reference_number.max' => 'Reference number cannot exceed 255 characters.',
            'initial_payment.notes.max' => 'Payment notes cannot exceed 500 characters.',

            // Service period
            'service_start_date.date' => 'Service start date must be a valid date.',
            'service_end_date.date' => 'Service end date must be a valid date.',
            'service_end_date.after_or_equal' => 'Service end date must be on or after the service start date.',

            // Beneficiaries
            'beneficiaries.array' => 'Beneficiaries must be submitted as a list.',
            'beneficiaries.*.name.required_with' => 'Please enter the beneficiary\'s name.',
            'beneficiaries.*.name.string' => 'Beneficiary name must be text.',
            'beneficiaries.*.name.max' => 'Beneficiary name cannot exceed 255 characters.',
            'beneficiaries.*.beneficiary_birthdate.required_with' => 'Please enter the beneficiary\'s birthdate.',
            'beneficiaries.*.beneficiary_birthdate.date' => 'Beneficiary birthdate must be a valid date.',
            'beneficiaries.*.beneficiary_birthdate.date_format' => 'Beneficiary birthdate must be in YYYY-MM-DD format.',
            'beneficiaries.*.beneficiary_birthdate.before_or_equal' => 'Beneficiary birthdate cannot be in the future.',
            'beneficiaries.*.beneficiary_relationship.required_with' => 'Please enter the beneficiary\'s relationship.',
            'beneficiaries.*.beneficiary_relationship.string' => 'Beneficiary relationship must be text.',
            'beneficiaries.*.beneficiary_relationship.max' => 'Beneficiary relationship cannot exceed 100 characters.',
        ];
    }
}
