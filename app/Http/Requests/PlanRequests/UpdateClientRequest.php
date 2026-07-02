<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'f_name' => ['required', 'string'],
            'l_name' => ['required', 'string'],
            'm_name' => ['nullable', 'string'],
            'sex' => ['required'],
            'dob' => ['required', 'date'],
            'address' => ['required'],
            'contact_number' => ['required'],
            'civil_status' => ['required'],
            'status' => ['required', 'in:active,resigned'],
        ];
    }
}
