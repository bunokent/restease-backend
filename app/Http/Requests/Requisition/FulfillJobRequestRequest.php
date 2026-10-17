<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FulfillJobRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0'],
            'service_provider' => ['required', 'string', 'max:255'],
            'mode_of_payment' => ['required', Rule::in(['cash', 'credit'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'price.required' => 'The fulfillment price is required.',
            'price.numeric' => 'The fulfillment price must be a number.',
            'service_provider.required' => 'The service provider is required.',
            'mode_of_payment.in' => 'The mode of payment must be cash or credit.',
        ];
    }
}
