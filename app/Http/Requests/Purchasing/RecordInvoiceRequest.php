<?php

namespace App\Http\Requests\Purchasing;

use App\Models\Delivery;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Records the invoice for a single net_15 delivery. The quantities and unit
 * costs are taken from the delivery itself, and the tax is computed from them at
 * the purchase order's tax rate — only the invoice number, shipping and the
 * uploaded copy of the invoice are supplied here. The invoice number must be
 * unique for the delivery's supplier.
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
            'invoice_number' => ['required', 'string', 'max:255'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            // The uploaded copy of the invoice is mandatory when recording.
            'invoice_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * Reject an invoice number already used by the same supplier.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $number = trim((string) $this->input('invoice_number'));

            if ($number === '') {
                return;
            }

            $deliveryId = $this->route('deliveryId');
            $delivery = $deliveryId ? Delivery::with('purchaseOrder')->find($deliveryId) : null;
            $supplierId = $delivery?->purchaseOrder?->supplier_id;

            if (! $supplierId) {
                return;
            }

            $exists = Invoice::query()
                ->where('supplier_id', $supplierId)
                ->where('invoice_number', $number)
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'invoice_number',
                    'This invoice number is already recorded for this supplier.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'invoice_number.required' => 'The invoice number is required.',
            'invoice_number.string' => 'The invoice number must be text.',
            'invoice_number.max' => 'The invoice number may not be longer than 255 characters.',
            'shipping_cost.numeric' => 'The shipping cost must be a valid number.',
            'shipping_cost.min' => 'The shipping cost cannot be negative.',
            'invoice_file.required' => 'An invoice copy upload is required.',
            'invoice_file.file' => 'The invoice copy must be a valid file.',
            'invoice_file.mimes' => 'The invoice copy must be a PDF or an image (JPG, PNG, WEBP).',
            'invoice_file.max' => 'The invoice copy may not be larger than 5 MB.',
        ];
    }
}
