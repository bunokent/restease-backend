<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateRefundRequest extends FormRequest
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
        // A refund may only be dated yesterday or today.
        $earliestRefundedAt = now()->subDay()->toDateString();

        return [
            'receipt_number' => ['required', 'string', 'max:255'],
            'receipt_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'refunded_at' => ['nullable', 'date', 'after_or_equal:'.$earliestRefundedAt, 'before_or_equal:now'],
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
            'receipt_file.required' => 'A refund receipt upload is required.',
            'receipt_file.mimes' => 'The receipt must be a PDF, JPG, PNG, or WEBP file.',
            'receipt_file.max' => 'The receipt file may not be larger than 5 MB.',
            'refunded_at.after_or_equal' => 'The refund date cannot be earlier than yesterday.',
            'refunded_at.before_or_equal' => 'The refund date cannot be in the future.',
            'refund_items.required' => 'At least one refund item is required.',
            'refund_items.min' => 'At least one refund item is required.',
            'refund_items.*.return_item_id.required' => 'Each refund item must reference a return item.',
            'refund_items.*.return_item_id.exists' => 'The selected item does not belong to this return slip.',
        ];
    }
}
