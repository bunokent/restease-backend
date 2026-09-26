<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClientPackageRequest extends FormRequest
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
            // Package fields
            'service_package_id' => ['sometimes', 'required', 'exists:service_packages,id'],
            'quantity' => ['sometimes', 'required', 'integer', 'min:1'],
            'installment_term' => ['nullable', 'integer', 'min:1'],
            'payment_frequency' => [
                'sometimes',
                'required',
                Rule::in(['monthly', 'annually', 'quarterly', 'one_time_payment']),
            ],
            'payment_start_date' => ['sometimes', 'required', 'date'],

            // Beneficiaries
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
            'beneficiary_birthdate.before' => 'Beneficiary birthdate must be before today.',
            'payment_end_date.after' => 'Payment end date must be after payment start date.',
            'service_end_date.after' => 'Service end date must be after service start date.',
        ];
    }
}
