<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class CreateDeliveryRequest extends FormRequest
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
            'purchase_order_id' => ['required', 'uuid', 'exists:purchase_orders,id'],
            'delivery_person' => ['required', 'string', 'max:255'],
            'delivery_number' => ['required', 'string', 'max:255', 'unique:deliveries,delivery_number'],
            'delivered_at' => ['required', 'date', 'date_format:Y-m-d\TH:i:s.v\Z'],

            // Parent guard — required|array|min:1
            'delivery_items' => ['required', 'array', 'min:1'],

            // Cross-check that the item actually belongs to the PO
            'delivery_items.*.purchase_item_id' => [
                'required',
                'exists:purchase_items,id',
                function ($attribute, $value, $fail) {
                    $poId = $this->input('purchase_order_id');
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

            'delivery_items.*.quantity' => [
                'required',
                'numeric',
                'min:1',
            ],

            // number_of_return must be <= quantity for the SAME row
            'delivery_items.*.number_of_return' => [
                'required',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) {
                    // $attribute looks like "delivery_items.0.number_of_return"
                    $index = explode('.', $attribute)[1];
                    $qty = (float) $this->input("delivery_items.{$index}.quantity", 0);

                    if ((float) $value > $qty) {
                        $fail('The number of return must not be greater than the quantity.');
                    }
                },
            ],

            // required_if (per-row) — reason required only when number_of_return > 0
            'delivery_items.*.reason' => [
                'nullable',
                'string',
                'max:500',
                function ($attribute, $value, $fail) {
                    $index = explode('.', $attribute)[1];
                    $returned = (float) $this->input("delivery_items.{$index}.number_of_return", 0);

                    if ($returned > 0 && blank($value)) {
                        $fail('A reason is required when returning items.');
                    }
                },
            ],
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
