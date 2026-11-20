<?php

namespace App\Http\Requests\Purchasing;

use App\Enums\WarrantyUnit;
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
        // Replacement deliveries may only be recorded from yesterday onwards.
        $earliestDeliveredAt = now()->subDay()->startOfDay()->toDateTimeString();

        return [
            'return_origin_id' => ['required', 'uuid', 'exists:return_slips,id'],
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
            'return_origin_id.required' => 'A replacement delivery must belong to a return slip.',
            'return_origin_id.exists' => 'The selected return slip does not exist.',
            'delivered_at.after_or_equal' => 'The delivered at date cannot be earlier than yesterday.',
            'delivery_items.required' => 'At least one replacement item is required.',
            'delivery_items.min' => 'At least one replacement item is required.',
            'delivery_items.*.return_item_id.required' => 'Each delivery item must reference a return item.',
            'delivery_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
