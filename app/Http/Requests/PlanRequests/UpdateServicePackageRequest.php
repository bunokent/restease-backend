<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServicePackageRequest extends FormRequest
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
            'casket_id' => ['sometimes', 'exists:caskets,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'terms' => ['sometimes', 'nullable', 'string'],
            'payment_frequency' => ['sometimes', 'in:monthly,quarterly,annually,one-time'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'base_price' => ['sometimes', 'numeric', 'min:0'],

            'inclusions_ids' => ['sometimes', 'array'],
            'inclusion_ids.*' => ['integer', 'exists:inclusions,id'],
        ];
    }
}
