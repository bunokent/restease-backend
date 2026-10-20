<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateFuneralCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $client = $this->route('client');

        return [
            // Client Profile (Inline client creation
            'new_client' => [
                'nullable',
                'array',
            ],
            'new_client.name' => [
                'required_with:new_client',
                'string',
                'max:255',
            ],
            'new_client.sex' => [
                'required_with:new_client',
                'in:male,female',
            ],
            'new_client.dob' => [
                'required_with:new_client',
                'date',
                'before:today',
            ],
            'new_client.address' => [
                'required_with:new_client',
                'string',
                'max:255',
            ],
            'new_client.contact_number' => [
                'required_with:new_client',
                'string',
                'max:20',
            ],
            'new_client.email' => [
                'nullable',
                'email',
                'unique:clients,email',
                'unique:users,email',
            ],
            'new_client.civil_status' => [
                'required_with:new_client',
                'in:single,married,widowed',
            ],

            // Deceased Profile
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['required', 'in:male,female'],
            'dob' => ['required', 'date', 'before:today'],
            'place_of_death' => ['nullable', 'string', 'max:255'],
            'civil_status' => ['nullable', 'in:single,married,widow,separated'],
            'religion' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'name_of_father' => ['nullable', 'string', 'max:255'],
            'mother_maid_name' => ['nullable', 'string', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:100'],

            // Package
            'client_package_id' => [
                'nullable',
                'required_without:new_package',
                Rule::exists('client_packages', 'id')
                    ->where('client_id', $client?->id),
            ],
            'new_package' => [
                'nullable',
                'required_without:client_package_id',
                'array',
            ],
            'new_package.service_package_id' => [
                'required_with:new_package',
                'exists:service_packages,id',
            ],
            'new_package.service_start_date' => [
                'required_with:new_package',
                'date',
            ],

            // Beneficiary ID - optional
            'beneficiary_id' => [
                'nullable',
                'integer',
                'exists:beneficiaries,id',
            ],

            'is_plan_holder' => ['nullable', 'boolean'],

            // Funeral Case
            'address' => ['required', 'string', 'max:255'],
            'interment_date' => ['nullable', 'date', 'after_or_equal:today'],
            'interment_time' => ['nullable', 'date_format:H:i'],
            'interment_place' => ['nullable', 'string', 'max:255'],
            'interment_type' => ['required', 'in:burial,cremation'],
        ];
    }

    public function messages(): array
    {
        return [
            /* ---------- Deceased Profile ---------- */
            'f_name.required' => 'The first name is required.',
            'f_name.string' => 'The first name must be a valid text.',
            'f_name.max' => 'The first name must not exceed 255 characters.',

            'l_name.required' => 'The last name is required.',
            'l_name.string' => 'The last name must be a valid text.',
            'l_name.max' => 'The last name must not exceed 255 characters.',

            'm_name.string' => 'The middle name must be a valid text.',
            'm_name.max' => 'The middle name must not exceed 255 characters.',

            'sex.required' => 'The sex is required.',
            'sex.in' => 'The sex must be either male or female.',

            'dob.required' => 'The date of birth is required.',
            'dob.date' => 'The date of birth must be a valid date.',
            'dob.before' => 'The date of birth must be a date before today.',

            'place_of_death.string' => 'The place of death must be a valid text.',
            'place_of_death.max' => 'The place of death must not exceed 255 characters.',

            'civil_status.in' => 'The civil status must be one of: single, married, widow, or separated.',

            'religion.string' => 'The religion must be a valid text.',
            'religion.max' => 'The religion must not exceed 100 characters.',

            'nationality.string' => 'The nationality must be a valid text.',
            'nationality.max' => 'The nationality must not exceed 100 characters.',

            'occupation.string' => 'The occupation must be a valid text.',
            'occupation.max' => 'The occupation must not exceed 255 characters.',

            'name_of_father.string' => "The father's name must be a valid text.",
            'name_of_father.max' => "The father's name must not exceed 255 characters.",

            'mother_maid_name.string' => "The mother's maiden name must be a valid text.",
            'mother_maid_name.max' => "The mother's maiden name must not exceed 255 characters.",

            'relationship.string' => 'The relationship must be a valid text.',
            'relationship.max' => 'The relationship must not exceed 100 characters.',

            /* ---------- Package ---------- */
            'client_package_id.required_without' => 'Either an existing package or a new package is required.',
            'client_package_id.exists' => 'The selected client package does not belong to this client.',

            'new_package.required_without' => 'Either an existing package or a new package is required.',
            'new_package.array' => 'The new package details are invalid.',

            'new_package.service_package_id.required_with' => 'Please select a service package.',
            'new_package.service_package_id.exists' => 'The selected service package does not exist.',

            'new_package.service_start_date.required_with' => 'The service start date is required.',
            'new_package.service_start_date.date' => 'The service start date must be a valid date.',

            /* ---------- Funeral Case ---------- */
            'address.required' => 'The address is required.',
            'address.string' => 'The address must be a valid text.',
            'address.max' => 'The address must not exceed 255 characters.',

            'interment_type.required' => 'The interment type is required.',
            'interment_type.in' => 'The interment type must be either burial or cremation.',

            'interment_date.date' => 'The interment date must be a valid date.',
            'interment_date.after_or_equal' => 'The interment date must be today or a future date.',

            'interment_time.date_format' => 'The interment time must be in 12-hour format (e.g. 02:30 PM).',

            'interment_place.string' => 'The interment place must be a valid text.',
            'interment_place.max' => 'The interment place must not exceed 255 characters.',
        ];
    }
}
