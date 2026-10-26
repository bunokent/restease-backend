<?php

namespace App\Http\Requests\Purchasing;

use App\Models\Delivery;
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
     * Keep the existing delivery type when the request does not send one.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('delivery_source')) {
            $existing = Delivery::find($this->route('id'));
            $this->merge(['delivery_source' => $existing?->delivery_source ?? 'supplier']);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $deliveryId = $this->route('id');

        return [
            'delivery_source' => ['required', 'in:supplier,internal'],
            'delivery_person' => ['required_if:delivery_source,supplier', 'nullable', 'string', 'max:255'],
            'delivery_number' => [
                'required_if:delivery_source,supplier',
                'nullable',
                'string',
                'max:255',
                Rule::unique('deliveries', 'delivery_number')->ignore($deliveryId),
            ],
            'employee_id' => ['required_if:delivery_source,internal', 'nullable', 'uuid', 'exists:employees,id'],
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

            // ── Delivery items ──────────────────────────────────────────
            'delivery_items' => ['required', 'array', 'min:1'],
            'delivery_items.*.purchase_item_id' => [
                'required',
                'exists:purchase_items,id',
                function ($attribute, $value, $fail) {
                    $delivery = Delivery::find($this->route('id'));
                    if (! $delivery || $delivery->purchase_order_id === null) {
                        return;
                    }

                    $belongs = DB::table('purchase_items')
                        ->where('id', $value)
                        ->where('purchase_order_id', $delivery->purchase_order_id)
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
