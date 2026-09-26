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
            'quantity' => ['required', 'integer', 'min:1'],
            'payment_frequency' => ['required', Rule::in(['monthly', 'annually', 'quarterly', 'one_time_payment'])],
            'installment_term' => ['nullable', 'integer'],
            'payment_start_date' => ['required', 'date'],
            'service_start_date' => ['nullable', 'date'],
            'service_end_date' => ['nullable', 'date', 'after_or_equal:service_start_date'],

            'beneficiaries' => ['nullable', 'array'],
            'beneficiaries.*.name' => ['required_with:beneficiaries', 'string', 'max:255'],
            'beneficiaries.*.beneficiary_birthdate' => ['required_with:beneficiaries', 'date', 'date_format:Y-m-d'],
            'beneficiaries.*.beneficiary_relationship' => ['required_with:beneficiaries', 'string', 'max:100'],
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

            // Quantity
            'quantity.required' => 'Please enter the quantity.',
            'quantity.integer' => 'Quantity must be a whole number.',
            'quantity.min' => 'Quantity must be at least 1.',

            // Payment frequency
            'payment_frequency.required' => 'Please select a mode of payment.',
            'payment_frequency.in' => 'The selected mode of payment is not supported.',

            // Installment term
            'installment_term.integer' => 'Installment term must be a whole number.',
            'installment_term.min' => 'Installment term must be at least 1 year.',
            'installment_term.max' => 'Installment term cannot exceed 10 years.',
            'installment_term.required_if' => 'Please select an installment term.',

            // Payment start date
            'payment_start_date.required' => 'Please select a payment start date.',
            'payment_start_date.date' => 'Payment start date must be a valid date.',
            'payment_start_date.after_or_equal' => 'Payment start date cannot be in the past.',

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
