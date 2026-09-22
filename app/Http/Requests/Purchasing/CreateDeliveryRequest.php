<?php

namespace App\Http\Requests\Purchasing;

// You can remove this if not used elsewhere in this file
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

// You can remove this if not used elsewhere in this file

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
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

            // Parent guard — required|array|min:1
            'delivery_items' => ['required', 'array', 'min:1'],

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
