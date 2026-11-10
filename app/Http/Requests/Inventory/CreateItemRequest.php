<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateItemRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required_without:items.*.item_name', 'nullable', 'exists:items,id'],
            'items.*.item_name' => ['required_without:items.*.item_id', 'nullable', 'string', 'max:255', 'unique:items,name'],
            'items.*.description' => ['required', 'string', 'max:255', 'unique:item_details,description'],
            'items.*.rop' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'items.*.item_unit' => ['required', 'string', 'max:255'],
            'items.*.is_wake_item' => ['sometimes', 'boolean'],
            'items.*.casket_id' => ['nullable', 'exists:caskets,id'],
            'items.*.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'item_id' => $this->filled('item_id') ? $this->item_id : null,
        ]);
    }
}
