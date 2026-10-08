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
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // Optional per-item override
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.request_item_id' => ['required_with:items', 'integer', 'exists:request_items,id'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0'],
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
