<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRequestItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // ---- Item detail resolution ----
            'item_detail_id' => [
                'nullable',
                'exists:item_details,id',
            ],

            'item_id' => [
                'nullable',
                'exists:items,id',
            ],

            // ---- New item creation (Case 1) ----
            'is_new_item' => [
                'sometimes',
                'boolean',
            ],

            'item_name' => [
                'required_if:is_new_item,true',
                'string',
                'max:255',
            ],

            // Item type is no longer chosen by requesters: items created
            // through a request are always "standard" (see ItemRequestController).
            'item_type' => [
                'nullable',
                'string',
                'max:50',
            ],

            'item_unit' => [
                'required_if:is_new_item,true',
                'string',
                'max:50',
            ],

            // ---- New detail description (Case 1 & 2) ----
            'item_detail_description' => [
                'required_without:item_detail_id',
                'string',
                'max:255',
            ],

            // ---- Common fields ----
            'quantity' => [
                'required',
                'numeric',
                'gt:0',
            ],

            'reason' => [
                'nullable',
                'string',
                'max:255',
            ],

            'needed_at' => [
                'nullable',
                'date',
                'after_or_equal:today',
            ],

            'casket_request_id' => [
                'nullable',
                'integer',
                'exists:casket_requests,id',
            ],

            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'item_detail_id.exists' => 'The selected item detail does not exist.',
            'item_id.exists' => 'The selected item does not exist.',

            'item_name.required_if' => 'Item name is required when creating a new item.',
            'item_name.max' => 'Item name may not be greater than 255 characters.',

            'item_type.string' => 'Item type must be a string.',
            'item_type.max' => 'Item type may not be greater than 50 characters.',
            'item_unit.required_if' => 'Item unit is required when creating a new item.',
            'item_unit.max' => 'Item unit may not be greater than 50 characters.',

            'item_detail_description.required_without' => 'Item description is required when creating a new detail.',

            'quantity.required' => 'Quantity is required.',
            'quantity.numeric' => 'Quantity must be a number.',
            'quantity.gt' => 'Quantity must be greater than zero.',

            'reason.max' => 'Reason may not be greater than 255 characters.',

            'needed_at.date' => 'Needed by must be a valid date.',
            'needed_at.after_or_equal' => 'Needed by must be today or a future date.',

            'casket_request_id.exists' => 'The selected job order does not exist.',
            'casket_request_id.integer' => 'The selected job order is invalid.',

            'items.*.image.mimes' => 'The image must be a file of type: jpg, jpeg, png.',
            'items.*.image.max' => 'The image must not be greater than 5MB.',
        ];
    }
}
