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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Client
            'f_name' => ['required', 'string'],
            'l_name' => ['required', 'string'],
            'm_name' => ['nullable', 'string'],
            'sex' => ['required'],
            'dob' => ['required', 'date'],
            'address' => ['required'],
            'contact_number' => ['required'],
            'civil_status' => ['required'],
            'status' => ['required'],

            // Package
            'service_package_id' => ['required', 'exists:service_packages,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'mode_of_payment' => [
                'required',
                Rule::in([
                    'monthly',
                    'annually',
                    'quarterly',
                    'one_time_payment',
                ]),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],

            // Beneficiaries
            'beneficiaries' => ['required', 'array', 'min:1'],

            'beneficiaries.*.name' => ['required', 'string'],
            'beneficiaries.*.beneficiary_birthdate' => ['required', 'date'],
            'beneficiaries.*.beneficiary_relationship' => ['required', 'string'],
        ];
    }
}
