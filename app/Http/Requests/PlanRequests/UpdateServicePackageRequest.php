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
            'casket_id' => ['sometimes', 'nullable', 'integer', 'exists:caskets,id'],
            'includes_cremation' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:active,inactive'],
            'available_payment_frequencies' => ['sometimes', 'array', 'min:1'],
            'available_payment_frequencies.*' => ['string', 'in:monthly,one_time_payment'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'base_price' => ['sometimes', 'numeric', 'min:0'],
            'discount' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'one_time_payment_discount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],

            'inclusion_ids' => ['sometimes', 'array'],
            'inclusion_ids.*' => ['integer', 'exists:inclusions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'casket_id.exists' => 'The selected casket does not exist.',
            'available_payment_frequencies.*.in' => 'Invalid payment frequency.',
            'inclusion_ids.*.exists' => 'One or more selected inclusions do not exist.',
        ];
    }
}
