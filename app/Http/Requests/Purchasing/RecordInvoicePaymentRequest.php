<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

class RecordInvoicePaymentRequest extends FormRequest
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
     */
    public function rules(): array
    {
        return [
            'amount_paid' => ['required', 'numeric', 'min:0.01'],
            // A payment is only trustworthy with its supporting paperwork: both
            // the receipt/reference number and the uploaded receipt are required.
            'reference_number' => ['required', 'string', 'max:255'],
            'receipt_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'paid_at' => ['required', 'date_format:Y-m-d H:i:s'],
        ];
    }

    /**
     * Human-readable messages for the required paperwork.
     */
    public function messages(): array
    {
        return [
            'reference_number.required' => 'A receipt number or reference is required.',
            'receipt_file.required' => 'A receipt file upload is required.',
            'receipt_file.mimes' => 'The receipt must be a PDF, JPG, PNG, or WEBP file.',
            'receipt_file.max' => 'The receipt file may not be larger than 5 MB.',
        ];
    }
}
