<?php

declare(strict_types=1);

namespace App\Http\Requests\PlanRequests;

use Illuminate\Foundation\Http\FormRequest;

class TransferPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role check handled by middleware
    }

    public function rules(): array
    {
        return [
            // Beneficiary must exist and belong to a package of this client
            // (verified in the controller, not here)
            'beneficiary_id' => ['nullable', 'integer', 'exists:beneficiaries,id'],

            // New client (the beneficiary becomes the new plan holder)
            'new_client' => ['required', 'array'],
            'new_client.f_name' => ['required', 'string', 'max:100'],
            'new_client.l_name' => ['required', 'string', 'max:100'],
            'new_client.m_name' => ['nullable', 'string', 'max:100'],
            'new_client.sex' => ['required', 'in:male,female'],
            'new_client.dob' => ['required', 'date', 'before:today'],
            'new_client.address' => ['required', 'string', 'max:255'],
            'new_client.contact_number' => ['required', 'string', 'max:20'],
            'new_client.email' => ['nullable', 'email', 'max:255', 'unique:clients,email'],
            'new_client.civil_status' => ['required', 'in:single,married,widowed'],

            // Optional free-text note for the audit trail
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'beneficiary_id.exists' => 'The selected beneficiary does not exist.',
            'new_client.email.unique' => 'A client with this email already exists.',
            'new_client.dob.before' => 'The date of birth must be in the past.',
        ];
    }
}
