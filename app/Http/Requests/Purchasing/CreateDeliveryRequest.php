<?php

namespace App\Http\Requests\Purchasing;

use App\Enums\WarrantyUnit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CreateDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Supplier deliveries keep the delivery number/person; in-house deliveries
     * use a rider employee instead.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('delivery_source')) {
            $this->merge(['delivery_source' => 'supplier']);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Deliveries may only be recorded from yesterday onwards — the earliest
        // selectable moment is the start of the previous day.
        $earliestDeliveredAt = now()->subDay()->startOfDay()->toDateTimeString();

        return [
            'purchase_order_id' => ['required', 'uuid', 'exists:purchase_orders,id'],
            'type' => ['sometimes', 'in:inbound,return'],
            'delivery_source' => ['required', 'in:supplier,in_house'],
            'delivery_person' => ['required_if:delivery_source,supplier', 'nullable', 'string', 'max:255'],
            'delivery_number' => [
                'required_if:delivery_source,supplier',
                'nullable',
                'string',
                'max:255',
                'unique:deliveries,delivery_number',
            ],
            'employee_id' => ['required_if:delivery_source,in_house', 'nullable', 'uuid', 'exists:employees,id'],
            'delivered_at' => [
                'required',
                'date',
                'after_or_equal:'.$earliestDeliveredAt,
                'before_or_equal:now',
            ],

            // ── Delivery items ──────────────────────────────────────────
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
            'delivery_items.*.quantity' => ['required', 'numeric', 'min:1'],
            'delivery_items.*.warranty' => ['required', 'numeric', 'min:1'],
            'delivery_items.*.warranty_unit' => ['required', Rule::in(WarrantyUnit::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'delivered_at.after_or_equal' => 'The delivered at date cannot be earlier than yesterday.',
            'delivery_items.required' => 'At least one delivery item is required.',
            'delivery_items.min' => 'At least one delivery item is required.',
        ];
    }
}
