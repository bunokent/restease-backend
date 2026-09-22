<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UpdateDeliveryRequest extends FormRequest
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
        $deliveryId = $this->route('delivery') ?? $this->route('id');

        return [
            'delivery_person' => ['required', 'string', 'max:255'],
            'delivery_number' => [
                'required',
                'string',
                'max:255',
                Rule::unique('deliveries', 'delivery_number')->ignore($deliveryId),
            ],
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

            'delivery_items' => ['required', 'array', 'min:1'],

            'delivery_items.*.purchase_item_id' => [
                'required',
                'exists:purchase_items,id',
                function ($attribute, $value, $fail) use ($deliveryId) {
                    if (! $deliveryId) {
                        return;
                    }

                    $poId = DB::table('deliveries')
                        ->where('id', $deliveryId)
                        ->value('purchase_order_id');

                    if (! $poId) {
                        return;
                    }

                    $belongs = DB::table('purchase_items')
                        ->where('id', $value)
                        ->where('purchase_order_id', $poId)
                        ->exists();

                    if (! $belongs) {
                        $fail('The selected item does not belong to this purchase order.');
                    }
                },
            ],

            'delivery_items.*.quantity' => ['required', 'numeric', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'delivery_items.required' => 'At least one delivery item is required.',
            'delivery_items.min' => 'At least one delivery item is required.',
        ];
    }
}
