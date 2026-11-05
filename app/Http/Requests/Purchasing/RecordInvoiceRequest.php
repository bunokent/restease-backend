<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Records the invoice for a single credit delivery. The quantities and unit
 * costs are taken from the delivery itself — only the tax, shipping and the
 * uploaded copy of the invoice are supplied here.
 */
class RecordInvoiceRequest extends FormRequest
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
            // The uploaded copy of the invoice is mandatory when recording.
            'invoice_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'tax_amount.numeric' => 'The tax amount must be a valid number.',
            'tax_amount.min' => 'The tax amount cannot be negative.',
            'shipping_cost.numeric' => 'The shipping cost must be a valid number.',
            'shipping_cost.min' => 'The shipping cost cannot be negative.',
            'invoice_file.required' => 'An invoice copy upload is required.',
            'invoice_file.file' => 'The invoice copy must be a valid file.',
            'invoice_file.mimes' => 'The invoice copy must be a PDF or an image (JPG, PNG, WEBP).',
            'invoice_file.max' => 'The invoice copy may not be larger than 5 MB.',
        ];
    }
}
