<?php

namespace App\Http\Requests\Purchasing;

use App\Http\Requests\Purchasing\Concerns\ValidatesPurchaseItemQuantities;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ConvertToPORequest extends FormRequest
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
            'purchase_orders' => ['nullable', 'array', 'required_without:rejected_items'],
            'purchase_orders.*.id' => ['nullable', 'distinct', 'exists:purchase_orders,id'],
            'purchase_orders.*.supplier_id' => ['required', 'exists:suppliers,id'],
            'purchase_orders.*.sub_total' => ['required', 'numeric', 'min:0'],
            'purchase_orders.*.total' => ['required', 'numeric', 'min:0'],
            'purchase_orders.*.tax_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'purchase_orders.*.tax_amount' => ['required', 'numeric', 'min:0'],
            'purchase_orders.*.payment_method' => ['required', 'in:cash,cheque'],
            'purchase_orders.*.payment_terms' => ['required', 'in:on_purchase,net_15'],
            'purchase_orders.*.needed_at' => ['required', 'date', 'date_format:Y-m-d'],
            'purchase_orders.*.shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'purchase_orders.*.status' => ['required', 'in:draft,pending'],

            'purchase_orders.*.purchase_items' => ['required', 'array', 'min:1'],
            'purchase_orders.*.purchase_items.*.request_item_id' => ['required', 'exists:request_items,id'],
            'purchase_orders.*.purchase_items.*.item_detail_id' => ['required', 'exists:item_details,id'],
            'purchase_orders.*.purchase_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'purchase_orders.*.purchase_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'purchase_orders.*.purchase_items.*.total' => ['required', 'numeric', 'min:0'],

            'rejected_items' => ['nullable', 'array', 'required_without:purchase_orders'],
            'rejected_items.*.request_item_id' => ['required', 'exists:request_items,id'],
            'rejected_items.*.reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'purchase_orders.*.needed_at.required' => 'A needed date is required for every purchase order.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $this->validatePurchaseItemQuantities($v);

            foreach ((array) $this->input('purchase_orders', []) as $index => $po) {
                if (! is_array($po)) {
                    continue;
                }

                if (($po['payment_terms'] ?? null) === 'on_purchase' && ($po['payment_method'] ?? null) !== 'cash') {
                    $v->errors()->add(
                        "purchase_orders.$index.payment_method",
                        'Pay-on-purchase orders can only use cash as the payment method.'
                    );
                }
            }
        });
    }
}
