<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReturnDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'return_origin_id' => ['required', 'uuid', 'exists:return_slips,id'],
            'delivery_person' => ['required', 'string', 'max:255'],
            'delivery_number' => [
                'required',
                'string',
                'max:255',
                'unique:deliveries,delivery_number',
            ],
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

            // ── Replacement items ────────────────────────────────────────
            'delivery_items' => ['required', 'array', 'min:1'],
            'delivery_items.*.return_item_id' => [
                'required',
                'uuid',
                Rule::exists('return_items', 'id')->where(
                    'return_slip_id',
                    $this->input('return_origin_id')
                ),
            ],
            'delivery_items.*.quantity' => ['required', 'numeric', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'return_origin_id.required' => 'A replacement delivery must belong to a return slip.',
            'return_origin_id.exists' => 'The selected return slip does not exist.',
            'delivery_items.required' => 'At least one replacement item is required.',
            'delivery_items.min' => 'At least one replacement item is required.',
            'delivery_items.*.return_item_id.required' => 'Each delivery item must reference a return item.',
            'delivery_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
