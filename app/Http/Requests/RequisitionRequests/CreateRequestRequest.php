<?php

namespace App\Http\Requests\RequisitionRequests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Request
            'employee_id' => ['required', 'uuid', 'exists:employees,id'],
            'status' => [
                'sometimes',
                Rule::in([
                    'pending',
                    'approved',
                    'declined',
                    'completed',
                ]),
            ],

            // Request Items
            'items' => ['required', 'array', 'min:1'],

            'items.*.item_id' => [
                'required',
                'uuid',
                'exists:items,id',
            ],

            'items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
            ],

            'items.*.status' => [
                'sometimes',
                Rule::in([
                    'pending',
                    'approved',
                    'declined',
                    'completed',
                ]),
            ],

            'items.*.reason' => [
                'nullable',
                'string',
                'max:255',
            ],

            'items.*.needed_at' => [
                'nullable',
                'date',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'At least one request item is required.',
            'items.array' => 'Items must be an array.',
            'items.min' => 'At least one request item is required.',

            'items.*.item_id.required' => 'An item is required.',
            'items.*.item_id.exists' => 'The selected item does not exist.',

            'items.*.quantity.required' => 'Quantity is required.',
            'items.*.quantity.numeric' => 'Quantity must be a number.',
            'items.*.quantity.gt' => 'Quantity must be greater than zero.',

            'employee_id.exists' => 'The selected employee does not exist.',
        ];
    }
}
