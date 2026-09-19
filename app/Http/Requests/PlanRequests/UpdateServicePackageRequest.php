<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServicePackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'casket_id' => ['sometimes', 'integer', 'exists:caskets,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
            'available_payment_frequencies' => ['sometimes', 'array', 'min:1'],
            'available_payment_frequencies.*' => ['string', 'in:monthly,quarterly,annually,one_time_payment'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'base_price' => ['sometimes', 'numeric', 'min:0', 'lte:price'],

            'inclusion_ids' => ['sometimes', 'array'],
            'inclusion_ids.*' => ['integer', 'exists:inclusions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'casket_id.exists' => 'The selected casket does not exist.',
            'available_payment_frequencies.*.in' => 'Invalid payment frequency.',
            'base_price.lte' => 'Base price must be less than or equal to price.',
            'inclusion_ids.*.exists' => 'One or more selected inclusions do not exist.',
        ];
    }
}
