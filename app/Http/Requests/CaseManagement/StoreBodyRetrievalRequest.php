<?php

namespace App\Http\Requests\CaseManagement;

use App\Enums\RoleName;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class StoreBodyRetrievalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            /* ---------- Deceased profile ---------- */
            // When set, the retrieval is linked to an existing profile
            // (one that already sits behind a funeral case) and the profile
            // fields below are not submitted.
            'deceased_profile_id' => ['nullable', 'uuid', 'exists:deceased_profiles,id'],
            'embalmer_id' => [
                'nullable',
                'uuid',
                'exists:employees,id',
            ],
            'f_name' => ['required_without:deceased_profile_id', 'string', 'max:255'],
            'l_name' => ['required_without:deceased_profile_id', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['required_without:deceased_profile_id', 'in:male,female'],
            'dob' => ['nullable', 'date', 'before:today'],
            'place_of_death' => ['nullable', 'string', 'max:255'],
            'civil_status' => ['nullable', 'in:single,married,widow,separated'],
            'religion' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'name_of_father' => ['nullable', 'string', 'max:255'],
            'mother_maid_name' => ['nullable', 'string', 'max:255'],
            'informant_name' => ['nullable', 'string', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:100'],
            'phone_number' => ['nullable', 'string', 'phone:PH'],

            /* ---------- Retrieval details ---------- */
            'hospital_or_morgue' => ['required', 'string', 'max:255'],
            'driver_id' => ['required', 'uuid', 'exists:employees,id'],
            'retrieved_at' => ['required', 'date'],
            'arrived_at' => ['required', 'date'],

            /* ---------- Death certificate ---------- */
            'death_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
            'death_certificate_received' => ['nullable', 'boolean'],

            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'deceased_profile_id.exists' => 'The selected deceased profile does not exist.',
            'f_name.required' => 'The first name is required.',
            'f_name.required_without' => 'The first name is required.',
            'l_name.required' => 'The last name is required.',
            'l_name.required_without' => 'The last name is required.',
            'sex.required' => 'The sex is required.',
            'sex.required_without' => 'The sex is required.',
            'sex.in' => 'The sex must be either male or female.',
            'dob.before' => 'The date of birth must be a date before today.',
            'driver_id.exists' => 'The selected driver does not exist.',
            'hospital_or_morgue.required' => 'The hospital or morgue is required.',
            'driver_id.required' => 'Please assign a driver.',
            'retrieved_at.required' => 'The retrieval date and time is required.',
            'arrived_at.required' => 'The arrival date and time is required.',
            'death_certificate.mimes' => 'The death certificate must be a PDF, JPG, JPEG, or PNG file.',
            'death_certificate.max' => 'The death certificate must not be larger than 2 MB.',
            'death_certificate.file' => 'The death certificate could not be uploaded. Please try again.',
            'phone_number.phone' => 'Enter a valid Philippine phone number.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $embalmerId = $this->validated('embalmer_id') ?? null;

            if ($embalmerId === null) {
                return;
            }

            $employee = Employee::with('user.roles')->find($embalmerId);
            if (! $employee) {
                $validator->errors()->add(
                    'embalmer_id',
                    'The selected embalmer does not exist.'
                );

                return;
            }

            if (! $employee->user?->roles->contains('name', RoleName::Embalmer->value)) {
                $validator->errors()->add(
                    'embalmer_id',
                    'The selected employee is not an embalmer.'
                );
            }
        });
    }
}
