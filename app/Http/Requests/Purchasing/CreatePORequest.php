<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreatePORequest extends FormRequest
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
            'purchase_orders' => ['required', 'array', 'min:1'],

            'purchase_orders.*.id' => ['nullable', 'exists:purchase_orders,id'],
            'purchase_orders.*.supplier_id' => ['required', 'exists:suppliers,id'],
            'purchase_orders.*.status' => ['nullable', 'in:draft,pending'],
            'purchase_orders.*.payment_method' => ['required', 'in:cash,cheque'],
            'purchase_orders.*.payment_terms' => ['required', 'in:on_purchase,credit'],
            'purchase_orders.*.needed_at' => ['nullable', 'date', 'date_format:Y-m-d'],
            'purchase_orders.*.tax_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'purchase_orders.*.shipping_charge' => ['nullable', 'numeric', 'min:0'],
            'purchase_orders.*.remarks' => ['nullable', 'string', 'max:500'],

            'purchase_orders.*.purchase_items' => ['required', 'array', 'min:1'],
            'purchase_orders.*.purchase_items.*.item_detail_id' => [
                'required',
                'exists:item_details,id',
                'distinct',
            ],
            'purchase_orders.*.purchase_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'purchase_orders.*.purchase_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'purchase_orders.*.purchase_items.*.total' => ['required', 'numeric', 'min:0'],
        ];
    }
}
