<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

class CreateItemRequestRequest extends FormRequest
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

            'items.*.item_id' => [
                'nullable',
                'required_if:items.*.is_new_item,false',
                'exists:items,id',
            ],

            'items.*.item_name' => [
                'required_if:items.*.is_new_item,true',
                'string',
                'max:255',
            ],

            'items.*.item_type' => [
                'required_if:items.*.is_new_item,true',
                'string',
                'max:50',
            ],

            'items.*.item_unit' => [
                'required_if:items.*.is_new_item,true',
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
                'required',
                'date',
            ],

            'items.*.image' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg',
                'max:5120',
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

            'items.*.item_detail_id.exists' => 'The selected item detail does not exist.',
            'items.*.item_id.exists' => 'The selected item does not exist.',
            'items.*.item_id.required_if' => 'Select at least one item.',

            'items.*.item_name.required_if' => 'Item name is required when creating a new item.',
            'items.*.item_type.required_if' => 'Item type is required when creating a new item.',
            'items.*.item_unit.required_if' => 'Item unit is required when creating a new item.',
            'items.*.item_detail_description.required_without' => 'Item description is required when creating a new detail.',

            'items.*.quantity.required' => 'Quantity is required.',
            'items.*.quantity.numeric' => 'Quantity must be a number.',
            'items.*.quantity.gt' => 'Quantity must be greater than zero.',

            'items.*.needed_at.required' => 'Please specify when the item is needed.',

            'items.*.image.mimes' => 'The image must be a file of type: jpg, jpeg, png.',
            'items.*.image.max' => 'The image must not be greater than 5MB.',
        ];
    }
}
