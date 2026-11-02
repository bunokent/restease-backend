<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fallback cash disbursement a property custodian raises by hand on an
 * approved pay-on-purchase order (e.g. a price mismatch left the approved
 * amount short).
 */
class CreatePurchaseOrderDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'max:255'],
            'requested_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'required_disbursement_date' => ['required', 'date', 'after_or_equal:today'],
            'payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'purpose.required' => 'The purpose is required.',
            'requested_amount.required' => 'The requested amount is required.',
            'requested_amount.min' => 'The requested amount must be greater than zero.',
            'required_disbursement_date.required' => 'The required disbursement date is required.',
            'required_disbursement_date.after_or_equal' => 'The required disbursement date must be today or later.',
            'payment_method.in' => 'The selected payment method is invalid.',
            'supporting_document.mimes' => 'The supporting document must be a PDF, JPG, JPEG, or PNG file.',
            'supporting_document.max' => 'The supporting document may not be larger than 5MB.',
        ];
    }
}
