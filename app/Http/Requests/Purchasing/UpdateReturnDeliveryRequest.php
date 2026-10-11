<?php

namespace App\Http\Requests\Purchasing;

use App\Models\Delivery;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReturnDeliveryRequest extends FormRequest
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
        $deliveryId = $this->route('id');
        $returnSlipId = Delivery::whereKey($deliveryId)->value('return_origin_id');

        return [
            'delivery_person' => ['required', 'string', 'max:255'],
            'delivery_number' => [
                'required',
                'string',
                'max:255',
                Rule::unique('deliveries', 'delivery_number')->ignore($deliveryId),
            ],
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

            // ── Replacement items ────────────────────────────────────────
            'delivery_items' => ['required', 'array', 'min:1'],
            'delivery_items.*.return_item_id' => [
                'required',
                'uuid',
                Rule::exists('return_items', 'id')->where(
                    'return_slip_id',
                    $returnSlipId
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
            'delivery_items.required' => 'At least one replacement item is required.',
            'delivery_items.min' => 'At least one replacement item is required.',
            'delivery_items.*.return_item_id.required' => 'Each delivery item must reference a return item.',
            'delivery_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
