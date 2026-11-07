<?php

namespace App\Http\Requests\Purchasing;

use App\Http\Requests\Purchasing\Concerns\ValidatesPurchaseItemQuantities;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePurchaseOrderRequest extends FormRequest
{
    use ValidatesPurchaseItemQuantities;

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
            // ── Header ──
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'sub_total' => ['required', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'tax_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', Rule::in(['cash', 'cheque'])],
            'payment_terms' => ['required', Rule::in(['on_purchase', 'net_15'])],
            'needed_at' => ['nullable', 'date'],
            'shipping_charge' => ['nullable', 'numeric', 'min:0'],

            // ── Purchase items ──
            'purchase_items' => ['required', 'array', 'min:1'],
            'purchase_items.*.id' => ['required', 'integer', 'exists:purchase_items,id'],
            'purchase_items.*.item_detail_id' => ['required', 'exists:item_details,id'],
            'purchase_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'purchase_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'purchase_items.*.total' => ['required', 'numeric', 'min:0'],
            'purchase_items.*.rejected' => ['sometimes', 'boolean'],
            'purchase_items.*.rejected_reason' => ['nullable', 'string', 'max:500'],

            // Source of truth for the pivot allocation
            'purchase_items.*.request_items' => ['sometimes', 'array'],
            'purchase_items.*.request_items.*.id' => ['required', 'integer', 'exists:request_items,id'],
            'purchase_items.*.request_items.*.quantity' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $this->validateFlatPurchaseItemQuantities($v);

            if ($this->input('payment_terms') === 'on_purchase' && $this->input('payment_method') !== 'cash') {
                $v->errors()->add(
                    'payment_method',
                    'Pay-on-purchase orders can only use cash as the payment method.'
                );
            }

            $items = $this->input('purchase_items', []);

            $hasActive = collect($items)->contains(
                fn ($i) => ! ($i['rejected'] ?? false)
            );
            if (! $hasActive) {
                $v->errors()->add(
                    'purchase_items',
                    'At least one item must remain active. You cannot reject all items.'
                );
            }

            foreach ($items as $i => $item) {
                if (($item['rejected'] ?? false) && blank($item['rejected_reason'] ?? null)) {
                    $v->errors()->add(
                        "purchase_items.$i.rejected_reason",
                        'A reason is required when rejecting an item.'
                    );
                }

                $allocated = collect($item['request_items'] ?? [])->sum('quantity');

                if ($allocated > ($item['quantity'] ?? 0) + 0.0001) {
                    $v->errors()->add(
                        "purchase_items.$i.request_items",
                        'Allocated request quantities exceed the purchase item quantity.'
                    );
                }
            }
        });
    }
}
