<?php

namespace App\Http\Requests\Purchasing;

use App\Enums\ReturnResolution;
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $resolutions = array_column(ReturnResolution::cases(), 'value');

        return [
            'purchase_order_id' => ['required', 'uuid', 'exists:purchase_orders,id'],
            'delivery_person' => ['required', 'string', 'max:255'],
            'delivery_number' => [
                'required',
                'string',
                'max:255',
                'unique:deliveries,delivery_number',
            ],
            'delivered_at' => ['required', 'date', 'before_or_equal:now'],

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
            'delivery_items.*.number_of_return' => ['required', 'integer', 'min:0'],

            // Optional fields — required only when number_of_return > 0 (enforced below)
            'delivery_items.*.reason' => ['nullable', 'string', 'max:255'],
            'delivery_items.*.returned_at' => ['nullable', 'date', 'before_or_equal:now'],
            'delivery_items.*.resolution' => ['nullable', Rule::in($resolutions)],
            'delivery_items.*.replacement_delivery_id' => ['nullable', 'uuid', 'exists:deliveries,id'],
            'delivery_items.*.refunded_amount' => ['nullable', 'numeric', 'min:0'],
            'delivery_items.*.receipt_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'delivery_items.required' => 'At least one delivery item is required.',
            'delivery_items.min' => 'At least one delivery item is required.',
        ];
    }

    /**
     * Conditional validation: when `number_of_return > 0`, the return-specific
     * fields become required based on the chosen resolution.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $items = $this->input('delivery_items', []);

            foreach ($items as $index => $item) {
                $qty = (float) ($item['quantity'] ?? 0);
                $returnQty = (int) ($item['number_of_return'] ?? 0);

                if ($returnQty <= 0) {
                    continue;
                }

                if ($returnQty > $qty) {
                    $validator->errors()->add(
                        "delivery_items.{$index}.number_of_return",
                        'The return quantity cannot exceed the delivered quantity.'
                    );

                    continue;
                }

                if (empty($item['reason'])) {
                    $validator->errors()->add(
                        "delivery_items.{$index}.reason",
                        'A reason is required when returning items.'
                    );
                }

                $resolution = $item['resolution'] ?? null;

                if (! in_array($resolution, ['pending', 'replaced', 'refunded'], true)) {
                    $validator->errors()->add(
                        "delivery_items.{$index}.resolution",
                        'The resolution is required when returning items.'
                    );

                    continue;
                }

                if ($resolution === ReturnResolution::Replaced->value
                    && empty($item['replacement_delivery_id'])) {
                    $validator->errors()->add(
                        "delivery_items.{$index}.replacement_delivery_id",
                        'A replacement delivery is required for replaced items.'
                    );
                }

                if ($resolution === ReturnResolution::Refunded->value) {
                    if (empty($item['refunded_amount']) || (float) $item['refunded_amount'] <= 0) {
                        $validator->errors()->add(
                            "delivery_items.{$index}.refunded_amount",
                            'A refund amount is required for refunded items.'
                        );
                    }

                    if (empty($item['receipt_number'])) {
                        $validator->errors()->add(
                            "delivery_items.{$index}.receipt_number",
                            'A receipt number is required for refunded items.'
                        );
                    }
                }
            }
        });
    }
}
