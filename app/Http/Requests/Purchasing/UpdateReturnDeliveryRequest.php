<?php

namespace App\Http\Requests\Purchasing;

use App\Enums\WarrantyUnit;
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
        $returnSlipId = Delivery::whereKey($deliveryId)->value('return_origin_id');

        // Replacement deliveries may only be dated from yesterday onwards.
        $earliestDeliveredAt = now()->subDay()->startOfDay()->toDateTimeString();

        return [
            'delivery_source' => ['required', 'in:supplier,in_house'],
            'delivery_person' => ['required_if:delivery_source,supplier', 'nullable', 'string', 'max:255'],
            'delivery_number' => [
                'required_if:delivery_source,supplier',
                'nullable',
                'string',
                'max:255',
                Rule::unique('deliveries', 'delivery_number')->ignore($deliveryId),
            ],
            'employee_id' => ['required_if:delivery_source,in_house', 'nullable', 'uuid', 'exists:employees,id'],
            'delivered_at' => [
                'required',
                'date',
                'after_or_equal:'.$earliestDeliveredAt,
                'before_or_equal:now',
            ],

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
            'delivery_items.*.warranty' => ['required', 'numeric', 'min:1'],
            'delivery_items.*.warranty_unit' => ['required', Rule::in(WarrantyUnit::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delivered_at.after_or_equal' => 'The delivered at date cannot be earlier than yesterday.',
            'delivery_items.required' => 'At least one replacement item is required.',
            'delivery_items.min' => 'At least one replacement item is required.',
            'delivery_items.*.return_item_id.required' => 'Each delivery item must reference a return item.',
            'delivery_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
