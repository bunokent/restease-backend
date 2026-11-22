<?php

namespace App\Http\Requests\CaseManagement;

use App\Models\Casket;
use App\Models\ClientPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateFuneralCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A client created inline cannot own a package that already exists, so
     * the package id is dropped whenever the client is created inline.
     */
    protected function prepareForValidation(): void
    {
        if (! empty($this->input('new_client'))) {
            $this->replace($this->except(['client_package_id', 'casket_id']));
        }
    }

    public function rules(): array
    {
        $client = $this->route('client');

        // A retrieval record supplies the deceased profile — including any
        // legacy free-form phone number — and those fields are locked in the
        // UI. Don't block filing a case over an old value we can no longer
        // parse; the API resource already falls back to the raw value.
        // Manually entered numbers do have to be valid: the resource formats
        // them for display, and an invalid value used to throw after the
        // case was saved, making the user retry and create a duplicate.
        $phoneRules = ['sometimes', 'nullable', 'string', 'max:20'];

        if (! $this->filled('body_retrieval_record_id')) {
            $phoneRules[] = 'phone:PH';
        }

        return [
            /* ----------------------------------------------------------
             * Body retrieval record — optional. When one is picked it
             * owns the deceased profile; otherwise the details come
             * with the request.
             * ---------------------------------------------------------- */
            'body_retrieval_record_id' => [
                'nullable',
                'uuid',
                'exists:body_retrieval_records,id',
            ],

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

            /* ----------------------------------------------------------
             * Deceased Profile — optional corrections on top of the
             * profile that came with the body retrieval record.
             * ---------------------------------------------------------- */
            'f_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'l_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'm_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sex' => ['sometimes', 'nullable', 'in:male,female'],
            'dob' => ['sometimes', 'nullable', 'date', 'before:today'],
            'place_of_death' => ['sometimes', 'nullable', 'string', 'max:255'],
            'civil_status' => ['sometimes', 'nullable', 'in:single,married,widow,separated'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nationality' => ['sometimes', 'nullable', 'string', 'max:100'],
            'occupation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name_of_father' => ['sometimes', 'nullable', 'string', 'max:255'],
            'mother_maid_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'informant_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'relationship' => ['sometimes', 'nullable', 'string', 'max:100'],
            // The informant phone is copied onto the deceased profile and the
            // API resource formats it as a PH number. Validate manually
            // entered values here so a bad value is reported as a field error
            // instead of failing the response after the case was saved.
            'phone_number' => $phoneRules,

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

            // Casket upgrade — only for an existing package
            'casket_id' => [
                'nullable',
                'integer',
                'exists:caskets,id',
            ],

            // Beneficiary ID - optional
            'beneficiary_id' => [
                'nullable',
                'integer',
                'exists:beneficiaries,id',
            ],

            // True when the deceased is the client / plan holder themselves.
            'is_plan_holder' => ['nullable', 'boolean'],

            // Funeral Case — the wake is scheduled from the wake board, so
            // the location and interment details are all optional here.
            'address' => ['nullable', 'string', 'max:255'],
            'interment_date' => ['nullable', 'date', 'after_or_equal:today'],
            'interment_time' => ['nullable', 'date_format:H:i'],
            'interment_place' => ['nullable', 'string', 'max:255'],
            'interment_type' => ['nullable', 'in:burial,cremation'],
        ];
    }

    /**
     * Without a body retrieval record there is no deceased profile to copy
     * from, so the details of the deceased have to come with the request.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $this->validateCasketUpgrade($v);

            if ($this->filled('body_retrieval_record_id')) {
                return;
            }

            $required = [
                'f_name' => 'The first name of the deceased is required.',
                'l_name' => 'The last name of the deceased is required.',
                'sex' => 'The sex of the deceased is required.',
            ];

            foreach ($required as $field => $message) {
                if (blank($this->input($field))) {
                    $v->errors()->add($field, $message);
                }
            }
        });
    }

    /**
     * An upgrade may only replace the package's current casket with a more
     * expensive one — the client is paying the difference.
     */
    private function validateCasketUpgrade(Validator $v): void
    {
        if (! $this->filled('casket_id')) {
            return;
        }

        if ($this->filled('new_package')) {
            $v->errors()->add(
                'casket_id',
                'A casket upgrade only applies when an existing package is used.'
            );

            return;
        }

        if (! $this->filled('client_package_id')) {
            return;
        }

        $package = ClientPackage::with(['casket', 'servicePackage.casket'])
            ->find($this->input('client_package_id'));

        $newCasket = Casket::find($this->input('casket_id'));

        if (! $package || ! $newCasket) {
            return;
        }

        $currentCasket = $package->casket ?? $package->servicePackage?->casket;

        if ($currentCasket && (float) $newCasket->price <= (float) $currentCasket->price) {
            $v->errors()->add(
                'casket_id',
                'The upgraded casket must be more expensive than the casket included in the package.'
            );
        }
    }

    public function messages(): array
    {
        return [
            /* ---------- Body Retrieval Record ---------- */
            'body_retrieval_record_id.uuid' => 'The selected body retrieval record is invalid.',
            'body_retrieval_record_id.exists' => 'The selected body retrieval record does not exist.',

            /* ---------- Deceased Profile ---------- */
            'f_name.string' => 'The first name must be a valid text.',
            'f_name.max' => 'The first name must not exceed 255 characters.',

            'l_name.string' => 'The last name must be a valid text.',
            'l_name.max' => 'The last name must not exceed 255 characters.',

            'm_name.string' => 'The middle name must be a valid text.',
            'm_name.max' => 'The middle name must not exceed 255 characters.',

            'sex.in' => 'The sex must be either male or female.',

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

            'informant_name.string' => 'The informant name must be a valid text.',
            'informant_name.max' => 'The informant name must not exceed 255 characters.',

            'relationship.string' => 'The relationship must be a valid text.',
            'relationship.max' => 'The relationship must not exceed 100 characters.',

            'phone_number.string' => 'The phone number must be a valid text.',
            'phone_number.max' => 'The phone number must not exceed 20 characters.',
            'phone_number.phone' => 'Enter a valid Philippine phone number.',

            /* ---------- Package ---------- */
            'client_package_id.required_without' => 'Either an existing package or a new package is required.',
            'client_package_id.exists' => 'The selected client package does not belong to this client.',

            'new_package.required_without' => 'Either an existing package or a new package is required.',
            'new_package.array' => 'The new package details are invalid.',

            'new_package.service_package_id.required_with' => 'Please select a service package.',
            'new_package.service_package_id.exists' => 'The selected service package does not exist.',

            'new_package.service_start_date.required_with' => 'The service start date is required.',
            'new_package.service_start_date.date' => 'The service start date must be a valid date.',

            /* ---------- Casket Upgrade ---------- */
            'casket_id.integer' => 'The selected casket is invalid.',
            'casket_id.exists' => 'The selected casket does not exist.',

            /* ---------- Funeral Case ---------- */
            'address.string' => 'The address must be a valid text.',
            'address.max' => 'The address must not exceed 255 characters.',

            'interment_type.in' => 'The interment type must be either burial or cremation.',

            'interment_date.date' => 'The interment date must be a valid date.',
            'interment_date.after_or_equal' => 'The interment date must be today or a future date.',

            'interment_time.date_format' => 'The interment time must be in 12-hour format (e.g. 02:30 PM).',

            'interment_place.string' => 'The interment place must be a valid text.',
            'interment_place.max' => 'The interment place must not exceed 255 characters.',
        ];
    }
}
