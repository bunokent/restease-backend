<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edits the editable parts of an invoice — the tax, shipping cost and the
 * uploaded copy. The line items stay tied to the delivery they were billed for.
 */
class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'invoice_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            // Lets the custodian clear an uploaded copy without replacing it.
            'remove_invoice_file' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'tax_amount.numeric' => 'The tax amount must be a valid number.',
            'tax_amount.min' => 'The tax amount cannot be negative.',
            'shipping_cost.numeric' => 'The shipping cost must be a valid number.',
            'shipping_cost.min' => 'The shipping cost cannot be negative.',
            'invoice_file.file' => 'The invoice copy must be a valid file.',
            'invoice_file.mimes' => 'The invoice copy must be a PDF or an image (JPG, PNG, WEBP).',
            'invoice_file.max' => 'The invoice copy may not be larger than 5 MB.',
        ];
    }
}
