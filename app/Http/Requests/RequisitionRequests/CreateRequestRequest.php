<?php

namespace App\Http\Requests\RequisitionRequests;

use Illuminate\Foundation\Http\FormRequest;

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
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'emp_role' => ['required', 'string'],

            // Request Items
            'items' => ['required', 'array', 'min:1'],

            'items.*.item_detail_id' => [
                'nullable',
                'exists:item_details,id',
            ],

            'items.*.item_name' => [
                'required_without:items.*.item_detail_id',
                'string',
                'max:255',
            ],

            'items.*.item_type' => [
                'required_without:items.*.item_detail_id',
                'string',
                'max:50',
            ],

            'items.*.item_unit' => [
                'required_without:items.*.item_detail_id',
                'string',
                'max:50',
            ],

            'items.*.item_detail_description' => [
                'required_without:items.*.item_detail_id',
                'string',
                'max:255',
            ],

            'items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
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
            'emp_role.required' => 'Employee Role is required.',
            'items.required' => 'At least one request item is required.',
            'items.array' => 'Items must be an array.',
            'items.min' => 'At least one request item is required.',

            'items.*.item_detail_id.exists' => 'The selected item does not exist.',

            'items.*.item_name.required_without' => 'Item name is required when not using an existing item.',
            'items.*.item_type.required_without' => 'Item type is required when not using an existing item.',
            'items.*.item_unit.required_without' => 'Item unit is required when not using an existing item.',
            'items.*.item_detail_description.required_without' => 'Item description is required when not using an existing item.',

            'items.*.quantity.required' => 'Quantity is required.',
            'items.*.quantity.numeric' => 'Quantity must be a number.',
            'items.*.quantity.gt' => 'Quantity must be greater than zero.',
        ];
    }
}
