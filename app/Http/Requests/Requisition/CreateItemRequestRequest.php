<?php

namespace App\Http\Requests\Requisition;

use App\Enums\RoleName;
use App\Models\Item;
use App\Models\ItemDetail;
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

            // Item type is no longer chosen by requesters: items created
            // through a request are always "standard" (see ItemRequestController).
            'items.*.item_type' => [
                'nullable',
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

            'items.*.casket_request_id' => [
                'nullable',
                'integer',
                'exists:casket_requests,id',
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
            'items.*.item_type.string' => 'Item type must be a string.',
            'items.*.item_unit.required_if' => 'Item unit is required when creating a new item.',
            'items.*.item_detail_description.required_without' => 'Item description is required when creating a new detail.',

            'items.*.quantity.required' => 'Quantity is required.',
            'items.*.quantity.numeric' => 'Quantity must be a number.',
            'items.*.quantity.gt' => 'Quantity must be greater than zero.',

            'items.*.needed_at.required' => 'Please specify when the item is needed.',

            'items.*.casket_request_id.exists' => 'The selected job order does not exist.',
            'items.*.casket_request_id.integer' => 'The selected job order is invalid.',

            'items.*.image.mimes' => 'The image must be a file of type: jpg, jpeg, png.',
            'items.*.image.max' => 'The image must not be greater than 5MB.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $items = $this->input('items', []);
            $seenNames = [];   // ★ track names claimed in this request
            $seenDescs = [];   // existing

            $role = (string) $this->input('emp_role', '');
            $canLinkJobOrder = in_array($role, [
                RoleName::Carpenter->value,
                RoleName::Painter->value,
                RoleName::Designer->value,
            ], true);

            if (! $canLinkJobOrder) {
                foreach ($items as $index => $item) {
                    if (! empty($item['casket_request_id'])) {
                        $validator->errors()->add(
                            "items.{$index}.casket_request_id",
                            'Only carpenter, painter, and designer requests can be linked to a job order.'
                        );
                    }
                }
            }

            foreach ($items as $index => $item) {
                $isNewItem = filter_var($item['is_new_item'] ?? false, FILTER_VALIDATE_BOOLEAN);

                // ---- New item name uniqueness ----
                if ($isNewItem && ! empty($item['item_name'])) {
                    $name = trim($item['item_name']);
                    $key = mb_strtolower($name);

                    if (isset($seenNames[$key])) {
                        $validator->errors()->add(
                            "items.{$index}.item_name",
                            'This item name is already used by item #'.($seenNames[$key] + 1).'.'
                        );
                    } else {
                        $seenNames[$key] = $index;

                        $exists = Item::query()
                            ->whereRaw('LOWER(name) = ?', [$key])
                            ->exists();

                        if ($exists) {
                            $validator->errors()->add(
                                "items.{$index}.item_name",
                                'This item name already exists.'
                            );
                        }
                    }
                }

                // ---- Existing description uniqueness check ----
                $isNewDetail = empty($item['item_detail_id'])
                    && ! empty($item['item_detail_description']);

                if ($isNewDetail) {
                    $desc = trim($item['item_detail_description']);
                    $dkey = mb_strtolower($desc);

                    if (isset($seenDescs[$dkey])) {
                        $validator->errors()->add(
                            "items.{$index}.item_detail_description",
                            'This description is already used by item #'.($seenDescs[$dkey] + 1).'.'
                        );

                        continue;
                    }
                    $seenDescs[$dkey] = $index;

                    $exists = ItemDetail::query()
                        ->whereRaw('LOWER(description) = ?', [$dkey])
                        ->exists();

                    if ($exists) {
                        $validator->errors()->add(
                            "items.{$index}.item_detail_description",
                            'This description already exists.'
                        );
                    }
                }
            }
        });
    }
}
