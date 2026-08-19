<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            // Client fields
            'f_name' => ['required', 'string'],
            'l_name' => ['required', 'string'],
            'm_name' => ['nullable', 'string'],
            'sex' => ['required', 'in:male,female'],
            'dob' => ['required', 'date'],
            'address' => ['required', 'string'],
            'contact_number' => ['required', 'string'],
            'civil_status' => ['required', 'in:single,married,widowed'],
            'status' => ['required', 'in:active,inactive'],

            // Package fields (optional - for updating package)
            'service_package_id' => ['nullable', 'exists:service_packages,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'mode_of_payment' => ['nullable', 'in:monthly,quarterly,annually,one_time_payment'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after:start_date'],

            // Beneficiaries (optional - for updating beneficiaries)
            'beneficiaries' => ['nullable', 'array'],
            'beneficiaries.*.id' => ['nullable', 'exists:beneficiaries,id'],
            'beneficiaries.*.name' => ['required_with:beneficiaries', 'string'],
            'beneficiaries.*.beneficiary_birthdate' => ['required_with:beneficiaries', 'date'],
            'beneficiaries.*.beneficiary_relationship' => ['required_with:beneficiaries', 'string'],
        ];
    }
}
