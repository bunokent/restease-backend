<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Closing a purchase-order line early (short fulfilment). `items` carries the
 * per-requestor attribution of the quantity that was actually delivered; it may
 * be omitted entirely when nothing was delivered.
 */
class CancelRemainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'items' => ['sometimes', 'array'],
            'items.*.request_item_id' => ['required', 'integer', 'exists:request_items,id'],
            'items.*.quantity_received' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.request_item_id.required' => 'Each distribution row needs a request item.',
            'items.*.request_item_id.exists' => 'One of the request items does not exist.',
            'items.*.quantity_received.required' => 'Each distribution row needs a quantity.',
            'items.*.quantity_received.min' => 'A distributed quantity cannot be negative.',
        ];
    }
}
