<?php

namespace App\Http\Requests\Transport;

use Illuminate\Foundation\Http\FormRequest;

class DispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // adjust if you have role-based auth
    }

    public function rules(): array
    {
        return [
            'rider_id' => ['required', 'uuid', 'exists:employees,id'],
            'scheduled_at' => ['required', 'date', 'after_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rider_id.required' => 'Please select a rider.',
            'rider_id.exists' => 'The selected rider does not exist.',
            'scheduled_at.required' => 'Please pick a scheduled date and time.',
            'scheduled_at.after_or_equal' => 'The scheduled time must be in the future.',
        ];
    }
}
