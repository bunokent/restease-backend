<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'receipt_number' => ['required', 'string', 'max:255'],
            // Optional on update — the existing receipt is kept when omitted.
            'receipt_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'refund_items' => ['required', 'array', 'min:1'],
            'refund_items.*.return_item_id' => [
                'required',
                'uuid',
                Rule::exists('return_items', 'id')->where(
                    'return_slip_id',
                    $this->route('id')
                ),
            ],
            'refund_items.*.refunded_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'refund_items.required' => 'At least one refund item is required.',
            'refund_items.min' => 'At least one refund item is required.',
            'refund_items.*.return_item_id.required' => 'Each refund item must reference a return item.',
            'refund_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
