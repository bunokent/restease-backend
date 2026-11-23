<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateServicePackageRequest extends FormRequest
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
            'casket_id' => ['nullable', 'exists:caskets,id'],
            'includes_cremation' => ['sometimes', 'boolean'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'terms' => ['nullable', 'string'],
            'available_payment_frequencies' => ['required', 'array', 'min:1'],
            'available_payment_frequencies.*' => ['string', 'in:monthly,one_time_payment'],
            'price' => ['required', 'numeric', 'min:0'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'discount' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'one_time_payment_discount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],

            'inclusion_ids' => ['sometimes', 'array'],
            'inclusion_ids.*' => ['integer', 'exists:inclusions,id'],
        ];
    }
}
