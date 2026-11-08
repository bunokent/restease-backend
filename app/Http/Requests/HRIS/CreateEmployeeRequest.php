<?php

namespace App\Http\Requests\HRIS;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateEmployeeRequest extends FormRequest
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
            'email' => ['required', 'email', 'unique:users,email'],
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['required', 'string', 'in:male,female'],
            'dob' => ['required', 'string', 'date_format:Y-m-d',  'before_or_equal:'.now()->subYears(18)->format('Y-m-d')],
            'civil_status' => ['required', 'string', Rule::in(['single', 'married', 'widowed', 'separated'])],
            'contact_number' => ['required', 'string', 'phone:PH'],
            'address' => ['required', 'string', 'max:255'],
            'signature' => ['required', 'string', 'max:2000000'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],

            // The educational background is optional — an employee may have at
            // most one. Once the section is filled in, its required fields are
            // validated like any other row.
            'educational_background' => ['nullable', 'array'],
            'educational_background.highest_attainment' => ['sometimes', 'required', 'string', Rule::in(['None', 'Elementary', 'High School', 'Senior High School', 'Vocational', 'College', 'Post Graduate'])],
            'educational_background.degree_or_program' => [
                Rule::requiredIf(fn () => in_array($this->input('educational_background.highest_attainment'), ['Vocational', 'College', 'Post Graduate'])),
                'nullable',
                'string',
                'max:255',
                Rule::when($this->input('educational_background.highest_attainment') === 'College', Rule::in(['Associate', 'Bachelor'])),
                Rule::when($this->input('educational_background.highest_attainment') === 'Post Graduate', Rule::in(["Master's", 'Doctorate'])),
            ],
            'educational_background.field_of_study' => [
                Rule::requiredIf(fn () => in_array($this->input('educational_background.highest_attainment'), ['Vocational', 'College', 'Post Graduate'])),
                'nullable',
                'string',
                'max:255',
            ],
            'educational_background.strand' => [
                Rule::requiredIf(fn () => $this->input('educational_background.highest_attainment') === 'Senior High School'),
                'nullable',
                'string',
                'max:255',
            ],
            'educational_background.institution' => [
                Rule::requiredIf(fn () => in_array($this->input('educational_background.highest_attainment'), ['Elementary', 'High School', 'Senior High School', 'Vocational', 'College', 'Post Graduate'])),
                'nullable',
                'string',
                'max:255',
            ],
            'educational_background.start_year' => [
                Rule::requiredIf(fn () => in_array($this->input('educational_background.highest_attainment'), ['Elementary', 'High School', 'Senior High School', 'Vocational', 'College', 'Post Graduate'])),
                'nullable',
                'integer',
                'min:1900',
                'max:2100',
            ],
            'educational_background.end_year' => [
                Rule::requiredIf(fn () => in_array($this->input('educational_background.highest_attainment'), ['Elementary', 'High School', 'Senior High School', 'Vocational', 'College', 'Post Graduate'])),
                'nullable',
                'integer',
                'min:1900',
                'max:2100',
            ],
            'educational_background.honors' => ['nullable', 'string', 'max:255'],

            'certificates' => ['nullable', 'array'],
            'certificates.*.certificate_name' => ['required', 'string', 'max:255'],
            'certificates.*.issuing_organization' => ['required', 'string', 'max:255'],
            'certificates.*.date_issued' => ['nullable', 'date_format:Y-m-d'],
            'certificates.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'certificates.*.credential_id' => ['nullable', 'string', 'max:255'],

            'licenses' => ['nullable', 'array'],
            'licenses.*.license_name' => ['required', 'string', 'max:255'],
            'licenses.*.issuing_authority' => ['required', 'string', 'max:255'],
            'licenses.*.license_number' => ['required', 'string', 'max:255'],
            'licenses.*.date_issued' => ['nullable', 'date_format:Y-m-d'],
            'licenses.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'licenses.*.status' => ['nullable', 'string', Rule::in(['Active', 'Expired', 'Renewed'])],

            'referrals' => ['nullable', 'array'],
            'referrals.*.type' => ['required', 'string', Rule::in(['internal', 'external'])],
            'referrals.*.referred_employee_id' => ['required_if:referrals.*.type,internal', 'nullable', 'uuid', 'exists:employees,id'],
            'referrals.*.referral_name' => ['required_if:referrals.*.type,external', 'nullable', 'string', 'max:255'],
            'referrals.*.referral_contact_number' => ['required_if:referrals.*.type,external', 'nullable', 'string', 'phone:PH'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Email is required.',
            'email.email' => 'Enter a valid email address.',
            'email.unique' => 'Email is already taken.',
            'f_name.required' => 'First name is required.',
            'f_name.max' => 'First name is too long.',
            'l_name.required' => 'Last name is required.',
            'l_name.max' => 'Last name is too long.',
            'm_name.max' => 'Middle name is too long.',
            'sex.required' => 'Sex is required.',
            'sex.in' => 'Sex is not a valid option.',
            'dob.required' => 'Date of birth is required.',
            'dob.date_format' => 'Date of birth must be YYYY-MM-DD.',
            'dob.before_or_equal' => 'Must be at least 18 years old.',
            'civil_status.required' => 'Civil status is required.',
            'civil_status.in' => 'Civil status is not a valid option.',
            'contact_number.required' => 'Contact number is required.',
            'contact_number.phone' => 'Enter a valid contact number.',
            'address.required' => 'Address is required.',
            'address.max' => 'Address is too long.',
            'signature.required' => 'Signature is required.',
            'roles.required' => 'Select at least one role.',
            'roles.array' => 'Select at least one role.',
            'roles.min' => 'Select at least one role.',
            'roles.*.integer' => 'Select a valid role.',
            'roles.*.exists' => 'Select a valid role.',
            'permissions.required' => 'Select at least one permission.',
            'permissions.array' => 'Select at least one permission.',
            'permissions.min' => 'Select at least one permission.',
            'permissions.*.integer' => 'Select a valid permission.',
            'permissions.*.exists' => 'Select a valid permission.',

            // The nested rows would otherwise read as
            // "The educational backgrounds.0.highest attainment field is
            // required." — far too long to sit under the input.
            'educational_background.required' => 'Educational background is required.',
            'educational_background.array' => 'Educational background is required.',
            'educational_background.highest_attainment.required' => 'Highest attainment is required.',
            'educational_background.highest_attainment.in' => 'Highest attainment is not a valid option.',
            'educational_background.degree_or_program.max' => 'Degree/program is too long.',
            'educational_background.field_of_study.max' => 'Field of study is too long.',
            'educational_background.institution.max' => 'Institution is too long.',
            'educational_background.start_year.integer' => 'Start year must be a number.',
            'educational_background.start_year.min' => 'Start year must be 1900 or later.',
            'educational_background.start_year.max' => 'Start year must be 2100 or earlier.',
            'educational_background.end_year.integer' => 'End year must be a number.',
            'educational_background.end_year.min' => 'End year must be 1900 or later.',
            'educational_background.end_year.max' => 'End year must be 2100 or earlier.',
            'educational_background.honors.max' => 'Honors is too long.',

            'certificates.*.certificate_name.required' => 'Certificate name is required.',
            'certificates.*.certificate_name.max' => 'Certificate name is too long.',
            'certificates.*.issuing_organization.required' => 'Issuing organization is required.',
            'certificates.*.issuing_organization.max' => 'Issuing organization is too long.',
            'certificates.*.date_issued.date_format' => 'Date issued must be YYYY-MM-DD.',
            'certificates.*.expiry_date.date_format' => 'Expiry date must be YYYY-MM-DD.',
            'certificates.*.credential_id.max' => 'Credential ID is too long.',

            'licenses.*.license_name.required' => 'License name is required.',
            'licenses.*.license_name.max' => 'License name is too long.',
            'licenses.*.issuing_authority.required' => 'Issuing authority is required.',
            'licenses.*.issuing_authority.max' => 'Issuing authority is too long.',
            'licenses.*.license_number.required' => 'License number is required.',
            'licenses.*.license_number.max' => 'License number is too long.',
            'licenses.*.date_issued.date_format' => 'Date issued must be YYYY-MM-DD.',
            'licenses.*.expiry_date.date_format' => 'Expiry date must be YYYY-MM-DD.',
            'licenses.*.status.in' => 'Status is not a valid option.',

            'referrals.*.type.required' => 'Referral type is required.',
            'referrals.*.type.in' => 'Referral type must be internal or external.',
            'referrals.*.referred_employee_id.required_if' => 'Select an employee to refer.',
            'referrals.*.referred_employee_id.uuid' => 'Select a valid employee.',
            'referrals.*.referred_employee_id.exists' => 'Select a valid employee.',
            'referrals.*.referral_name.required_if' => 'Referral name is required.',
            'referrals.*.referral_name.max' => 'Referral name is too long.',
            'referrals.*.referral_contact_number.required_if' => 'Referral contact number is required.',
            'referrals.*.referral_contact_number.phone' => 'Enter a valid contact number.',
        ];
    }

    /**
     * Friendlier names for the nested rows.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'educational_background' => 'educational background',
            'educational_background.highest_attainment' => 'highest attainment',
            'educational_background.degree_or_program' => 'degree/program',
            'educational_background.field_of_study' => 'field of study',
            'educational_background.institution' => 'institution',
            'educational_background.start_year' => 'start year',
            'educational_background.end_year' => 'end year',
            'educational_background.honors' => 'honors',
            'certificates.*.certificate_name' => 'certificate name',
            'certificates.*.issuing_organization' => 'issuing organization',
            'certificates.*.date_issued' => 'date issued',
            'certificates.*.expiry_date' => 'expiry date',
            'certificates.*.credential_id' => 'credential ID',
            'licenses.*.license_name' => 'license name',
            'licenses.*.issuing_authority' => 'issuing authority',
            'licenses.*.license_number' => 'license number',
            'licenses.*.date_issued' => 'date issued',
            'licenses.*.expiry_date' => 'expiry date',
            'licenses.*.status' => 'status',
            'referrals.*.type' => 'referral type',
            'referrals.*.referred_employee_id' => 'referred employee',
            'referrals.*.referral_name' => 'referral name',
            'referrals.*.referral_contact_number' => 'referral contact number',
        ];
    }
}
