<?php

namespace App\Http\Requests\Purchasing;

use App\Enums\ReturnResolution;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReturnSlipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        // Returns may only be recorded from yesterday onwards.
        $earliestReturnedAt = now()->subDay()->startOfDay()->toDateTimeString();

        return [
            'delivery_id' => ['required', 'uuid', 'exists:deliveries,id'],
            'returned_at' => [
                'required',
                'date',
                'after_or_equal:'.$earliestReturnedAt,
                'before_or_equal:now',
            ],
            'note' => ['nullable', 'string'],
            'return_items' => ['required', 'array', 'min:1'],
            'return_items.*.delivery_item_id' => ['required', 'uuid', 'exists:delivery_items,id'],
            'return_items.*.quantity' => ['required', 'numeric', 'min:1'],
            'return_items.*.reason' => ['required', 'string', 'max:255'],
            'return_items.*.resolution' => ['required', Rule::in(array_column(ReturnResolution::cases(), 'value'))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'returned_at.after_or_equal' => 'The returned at date cannot be earlier than yesterday.',
        ];
    }
}
