<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $clientId = $this->route('client') ? $this->route('client')->id : null;

        return [
            // Client fields only
            'f_name' => ['sometimes', 'required', 'string', 'max:255'],
            'l_name' => ['sometimes', 'required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['sometimes', 'required', Rule::in(['male', 'female'])],
            'dob' => ['sometimes', 'required', 'date', 'before:today'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
            'contact_number' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => ['nullable', 'email', Rule::unique('clients')->ignore($clientId)],
            'civil_status' => ['sometimes', 'required', Rule::in(['single', 'married', 'widowed'])],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive', 'deceased'])],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'This email is already registered.',
            'dob.before' => 'Date of birth must be before today.',
        ];
    }
}
