<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateClientRequest extends FormRequest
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
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            // Client fields
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'dob' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:500'],
            'contact_number' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'unique:clients,email'],
            'civil_status' => ['required', Rule::in(['single', 'married', 'widowed'])],

            // Package fields
            'service_package_id' => ['required', 'exists:service_packages,id'],
            'installment_term' => ['nullable', 'integer', 'min:1'], // in years
            'payment_frequency' => [
                'required',
                Rule::in(['monthly', 'one_time_payment']),
            ],
            'service_start_date' => ['nullable', 'date'],
            'service_end_date' => ['nullable', 'date', 'after:service_start_date'],

            // First payment is collected as part of enrollment. The payment
            // start date is set to today automatically.
            'initial_payment' => ['required', 'array'],
            'initial_payment.payment_method' => ['required', Rule::in(['gcash', 'credit_card', 'cash', 'bank_transfer'])],
            'initial_payment.reference_number' => ['nullable', 'string', 'max:255'],
            'initial_payment.notes' => ['nullable', 'string', 'max:500'],

            // Beneficiaries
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
            'email.unique' => 'This email is already registered.',
            'dob.before' => 'Date of birth must be before today.',
            'beneficiary.beneficiary_birthdate.before' => 'Beneficiary birthdate must be before today.',

            'service_end_date.after' => 'Service end date must be after service start date.',
        ];
    }
}
