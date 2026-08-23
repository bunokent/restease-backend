<?php

namespace App\Http\Requests\Inventory;

use App\Enums\ItemInventoryLogType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemInventoryLogs extends FormRequest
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
            'item_detail_id' => ['required', 'exists:item_details,id'],
            'quantity_change' => ['required', 'numeric', 'not_in:0'],
            'type' => ['required', Rule::enum(ItemInventoryLogType::class)],
            'note' => ['required_if:type,'.ItemInventoryLogType::Adjustment->value, 'string', 'max:255'],
        ];
    }
}
