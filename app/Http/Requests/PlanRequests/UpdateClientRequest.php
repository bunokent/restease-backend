<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientRequest extends FormRequest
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
        $clientId = $this->route('client') ? $this->route('client')->id : null;

        return [
            // Client fields
            'f_name' => ['sometimes', 'required', 'string', 'max:255'],
            'l_name' => ['sometimes', 'required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['sometimes', 'required', Rule::in(['male', 'female'])],
            'dob' => ['sometimes', 'required', 'date', 'before:today'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
            'contact_number' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['nullable', 'email', Rule::unique('clients')->ignore($clientId)],
            'civil_status' => ['sometimes', 'required', Rule::in(['single', 'married', 'widowed'])],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive', 'deceased'])],

            // Package fields (for updating existing package or adding new)
            'client_package_id' => ['nullable', 'exists:client_packages,id'],
            'service_package_id' => ['nullable', 'exists:service_packages,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'installment_term' => ['nullable', 'integer', 'min:1'],
            'mode_of_payment' => [
                'nullable',
                Rule::in(['monthly', 'annually', 'quarterly', 'one_time_payment']),
            ],
            'payment_start_date' => ['nullable', 'date'],
            'payment_end_date' => ['nullable', 'date', 'after:payment_start_date'],
            'service_start_date' => ['nullable', 'date'],
            'service_end_date' => ['nullable', 'date', 'after:service_start_date'],

            // Package status update
            'package_status' => ['nullable', Rule::in(['active', 'suspended', 'transferred'])],
            'payment_status' => ['nullable', Rule::in(['pending', 'partial', 'fully_paid', 'overdue'])],
            'service_status' => ['nullable', Rule::in(['pending', 'ready_for_use', 'in_use', 'completed', 'cancelled'])],

            // Beneficiaries (for updating beneficiaries)
            'beneficiaries' => ['nullable', 'array'],
            'beneficiaries.*.id' => ['nullable', 'exists:beneficiaries,id'],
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
            'payment_end_date.after' => 'Payment end date must be after payment start date.',
            'service_end_date.after' => 'Service end date must be after service start date.',
        ];
    }
}
