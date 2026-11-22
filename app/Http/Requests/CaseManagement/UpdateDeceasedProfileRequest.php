<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeceasedProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Admin-only edit of the deceased profile attached to a case. Every field
     * the wake schedule detail view shows is editable; the informant block
     * lives on the same `deceased_profiles` row.
     */
    public function rules(): array
    {
        return [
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
            'informant_name' => ['nullable', 'string', 'max:255'],
            'relationship' => ['nullable', 'string', 'max:100'],
            'phone_number' => ['nullable', 'string', 'max:20', 'phone:PH'],
            'interment_type' => ['nullable', 'in:burial,cremation'],
        ];
    }

    public function messages(): array
    {
        return [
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

            'informant_name.string' => 'The informant name must be a valid text.',
            'informant_name.max' => 'The informant name must not exceed 255 characters.',

            'relationship.string' => 'The relationship must be a valid text.',
            'relationship.max' => 'The relationship must not exceed 100 characters.',

            'phone_number.string' => 'The phone number must be a valid text.',
            'phone_number.max' => 'The phone number must not exceed 20 characters.',
            'phone_number.phone' => 'Enter a valid Philippine phone number.',

            'interment_type.in' => 'The interment type must be either burial or cremation.',
        ];
    }
}
