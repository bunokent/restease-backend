<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSupplierRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'contact_person' => ['required', 'string', 'max:255'],
            'contact_number' => ['required', 'string', 'phone:PH'],
            'address' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', 'in:active,inactive'],
            'since' => ['required', 'integer', 'min:1900', 'max:'.date('Y')],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.phone' => 'The contact number must be valid.',
            'since.min' => 'Year must be 1900 or later.',
            'since.max' => 'Year must be '.date('Y').' or earlier.',
        ];
    }
}
