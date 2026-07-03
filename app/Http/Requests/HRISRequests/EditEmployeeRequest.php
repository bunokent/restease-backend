<?php

namespace App\Http\Requests\HRISRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EditEmployeeRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255'],
            'f_name' => ['required', 'string', 'max:50'],
            'l_name' => ['required', 'string', 'max:50'],
            'm_name' => ['required', 'string', 'max:50'],
            'sex' => ['required', 'string', 'in:male,female'],
            'employment_status' => ['required', 'string', 'in:active,resigned,terminated'],
            'dob' => ['required', 'string', 'max:50'],
            'civil_status' => ['required', 'string', Rule::in(['single', 'married', 'widowed', 'separated'])],
            'contact_number' => ['required', 'string', 'max:25'],
            'address' => ['required', 'string', 'max:255'],
        ];
    }
}
