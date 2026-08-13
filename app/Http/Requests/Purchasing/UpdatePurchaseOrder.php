<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseOrder extends FormRequest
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
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'sub_total' => ['required', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'tax_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['required', 'numeric', 'min:0'],
            'mode_of_payment' => ['required', 'in:cash,credit,cod'],
            'due_date' => ['nullable', 'date', 'date_format:Y-m-d'],

            'purchase_items' => ['required', 'array', 'min:1'],
            'purchase_items.*.id' => ['required', 'exists:purchase_items,id'],
            'purchase_items.*.request_item_ids' => ['required', 'array', 'min:1', 'distinct:strict'],
            'purchase_items.*.request_item_ids.*' => ['exists:request_items,id'],
            'purchase_items.*.item_detail_id' => ['required', 'exists:item_details,id'],
            'purchase_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'purchase_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'purchase_items.*.total' => ['required', 'numeric', 'min:0'],
            'purchase_items.*.rejected' => ['sometimes', 'boolean'],
            'purchase_items.*.rejected_reason' => ['nullable', 'string', 'max:500', 'required_if:rejected,true'],
        ];
    }
}
