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
            'm_name' => ['required', 'string', 'max:255'],
            'sex' => ['required', 'string', 'in:male,female'],
            'dob' => ['required', 'string', 'date_format:Y-m-d',  'before_or_equal:'.now()->subYears(18)->format('Y-m-d')],
            'civil_status' => ['required', 'string', Rule::in(['single', 'married', 'widowed', 'separated'])],
            'contact_number' => ['required', 'string', 'phone:PH'],
            'address' => ['required', 'string', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => 'The first name field is required.',
            'l_name.required' => 'The last name field is required.',
            'm_name.required' => 'The middle name field is required.',
            'dob.required' => 'The date of birth field is required.',
            'dob.date_format' => 'The date of birth format must be YYYY-MM-DD',
            'dob.before_or_equal' => 'Must be at least 18 years old.',
            'contact_number.phone' => 'The contact number must be valid.',
        ];
    }
}
