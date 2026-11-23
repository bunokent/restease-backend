<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApprovePreRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'remarks' => ['nullable', 'string', 'max:1000'],

            // Initial payment recorded together with the approval. Defaults to
            // cash when the reviewer does not supply payment details.
            'payment_method' => [
                'sometimes',
                'nullable',
                Rule::in(['gcash', 'credit_card', 'card', 'cash', 'bank_transfer', 'check']),
            ],
            // Method-specific invoice details. The review form only shows the
            // fields relevant to the selected method; cash shows none of them.
            'account_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'card_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'check_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'check_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
