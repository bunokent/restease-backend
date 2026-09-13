<?php

namespace App\Http\Requests\Purchasing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateDeliveryRequest extends FormRequest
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
            'purchase_order_id' => ['required', 'uuid', 'exists:purchase_orders,id'],
            'delivery_person' => ['required', 'string'],
            'delivered_at' => ['required', 'date'],
            'delivery_items' => ['required', 'array', 'min:1'],
            'proof_of_delivery' => ['required',
                'file',
                'mimes:jpg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:10240',
            ],
            'delivery_items.*.item_detail_id' => ['required', 'exists:item_details,id'],
            'delivery_items.*.quantity' => ['required', 'numeric', 'min:1'],
            'delivery_items.*.number_of_return' => ['required', 'numeric', 'min:0'],
            'delivery_items.*.reason' => ['required_unless:delivery_items.*.number_of_return,0', 'string'],
        ];
    }
}
