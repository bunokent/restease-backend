<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateReturnRequest extends FormRequest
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
            'return_items' => ['required', 'array', 'min:1'],
            'return_items.*.delivery_item_id' => ['required', 'exists:delivery_items,id'],
            'return_items.*.quantity' => ['required', 'numeric', 'min:1', 'max:99999'],
            'return_items.*.reason' => ['required', 'string', 'max:255'],
            'return_items.*.resolution' => ['nullable', 'string', 'max:255'],
            'return_items.*.receipt_number' => ['nullable', 'string', 'max:255'],
            'return_items.*.refund_amount' => ['nullable', 'numeric', 'min:0'],
            'return_items.*.delivery_replacement_id' => ['nullable', 'exists:deliveries,id'],
        ];
    }
}
