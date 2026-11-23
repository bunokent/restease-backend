<?php

namespace App\Http\Requests\PlanRequests;

use App\Models\ServicePackage;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Lightweight pre-order submitted by an authenticated client. The client is
 * resolved from the authenticated user, never from request input.
 */
class PreOrderRequest extends FormRequest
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
            'service_package_id' => [
                'required',
                Rule::exists('service_packages', 'id')->where('status', 'active'),
            ],
            'payment_frequency' => [
                'required',
                Rule::in(['monthly', 'one_time_payment']),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $package = ServicePackage::find($this->input('service_package_id'));

                    if ($package && ! in_array($value, $package->available_payment_frequencies ?? [], true)) {
                        $fail('The selected payment frequency is not available for this package.');
                    }
                },
            ],
            'installment_term' => [
                'nullable',
                'required_if:payment_frequency,monthly',
                'integer',
                'min:1',
                'max:5',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'installment_term.required_if' => 'Payment terms are required for monthly payments.',
        ];
    }
}
