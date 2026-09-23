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
            'quantity' => ['required', 'integer', 'min:1'],
            'installment_term' => ['nullable', 'integer', 'min:1'], // in years
            'payment_frequency' => [
                'required',
                Rule::in(['monthly', 'annually', 'quarterly', 'one_time_payment']),
            ],
            'payment_start_date' => ['required', 'date'],
            'service_start_date' => ['nullable', 'date'],
            'service_end_date' => ['nullable', 'date', 'after:service_start_date'],

            // Beneficiaries
            'beneficiaries' => ['nullable', 'array'],
            'beneficiaries.*.name' => ['required_with:beneficiaries', 'string', 'max:255'],
            'beneficiaries.*.beneficiary_birthdate' => ['required_with:beneficiaries', 'date', 'before:today'],
            'beneficiaries.*.beneficiary_relationship' => ['required_with:beneficiaries', 'string', 'max:100'],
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
            'beneficiary_birthdate.before' => 'Beneficiary birthdate must be before today.',

            'service_end_date.after' => 'Service end date must be after service start date.',
        ];
    }
}
