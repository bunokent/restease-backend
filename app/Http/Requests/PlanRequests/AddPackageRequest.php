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
            'mode_of_payment' => ['required', Rule::in(['monthly', 'annually', 'quarterly', 'one_time_payment'])],
            'installment_term' => ['required', 'integer', 'min:1'],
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
            'installment_term.required_if' => 'Installment term is required for monthly, quarterly, or annual payments',
            'service_package_id.required' => 'Please select a service package',
            'service_package_id.exists' => 'The selected service package does not exist',
        ];
    }
}
