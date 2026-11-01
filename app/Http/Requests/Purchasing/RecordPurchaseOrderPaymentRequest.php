<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A pay-on-purchase payment: an itemised set of purchase items (with quantity
 * and unit cost), plus the tax / shipping / discount adjustments and the
 * receipt that backs the transaction. The payment method is taken from the
 * purchase order itself, not the request.
 */
class RecordPurchaseOrderPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'paid_at' => ['required', 'date'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'receipt_number' => ['required', 'string', 'max:255'],
            'receipt_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'notes' => ['nullable', 'string'],

            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_item_id' => ['required', 'integer', 'exists:purchase_items,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'paid_at.required' => 'The payment date is required.',
            'receipt_number.required' => 'The receipt number is required.',
            'receipt_file.required' => 'A receipt file is required.',
            'receipt_file.mimes' => 'The receipt must be a PDF, JPG, JPEG, or PNG file.',
            'receipt_file.max' => 'The receipt may not be larger than 5MB.',
            'lines.required' => 'Select at least one item to pay for.',
            'lines.min' => 'Select at least one item to pay for.',
            'lines.*.purchase_item_id.required' => 'Each line must reference a purchase item.',
            'lines.*.purchase_item_id.exists' => 'One of the selected items does not exist.',
            'lines.*.quantity.required' => 'Each line needs a quantity.',
            'lines.*.quantity.min' => 'Each line quantity must be greater than zero.',
            'lines.*.unit_cost.required' => 'Each line needs a unit cost.',
            'lines.*.unit_cost.min' => 'Each line unit cost cannot be negative.',
        ];
    }
}
