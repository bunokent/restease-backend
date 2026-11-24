<?php

namespace App\Http\Requests\PlanRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPreRegistrationRequest extends FormRequest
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
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])],
            // Omitted = both queues (legacy behaviour). Admin/Frontdesk pass
            // "visitor" for pre-registrations and "client" for pre-orders.
            'applicant_type' => ['sometimes', Rule::in(['visitor', 'client'])],
        ];
    }
}
