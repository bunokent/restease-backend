<?php

namespace App\Http\Requests\PlanRequests;

use App\Models\ServicePackage;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Public submission from a visitor. The applicant supplies the same personal
 * details required by CreateClientRequest plus the chosen package terms.
 */
class CreatePreRegistrationRequest extends FormRequest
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
                $this->availableFrequencyRule(),
            ],
            'installment_term' => [
                'nullable',
                'required_if:payment_frequency,monthly',
                'integer',
                'min:1',
                'max:5',
            ],

            // Applicant details (same fields as client creation).
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'm_name' => ['nullable', 'string', 'max:255'],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'dob' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:500'],
            'contact_number' => ['required', 'string', 'max:20', 'phone:PH'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('clients', 'email'),
                Rule::unique('users', 'email'),
                Rule::unique('pre_registrations', 'email')->where(
                    fn ($query) => $query->where('status', 'pending')
                ),
            ],
            'civil_status' => ['required', Rule::in(['single', 'married', 'widowed'])],

            'beneficiary' => ['nullable', 'array'],
            'beneficiary.name' => ['required_with:beneficiary', 'string', 'max:255'],
            'beneficiary.beneficiary_birthdate' => ['required_with:beneficiary', 'date', 'before:today'],
            'beneficiary.beneficiary_relationship' => ['required_with:beneficiary', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_number.phone' => 'Enter a valid Philippine contact number.',
            'email.unique' => 'This email is already registered.',
            'installment_term.required_if' => 'Payment terms are required for monthly payments.',
            'dob.before' => 'Date of birth must be before today.',
            'beneficiary.beneficiary_birthdate.before' => 'Beneficiary birthdate must be before today.',
        ];
    }

    private function availableFrequencyRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $package = ServicePackage::find($this->input('service_package_id'));

            if ($package && ! in_array($value, $package->available_payment_frequencies ?? [], true)) {
                $fail('The selected payment frequency is not available for this package.');
            }
        };
    }
}
