<?php

namespace App\Http\Requests\PlanRequests;

use App\Models\Casket;
use App\Models\ClientPackage;
use App\Models\ServicePackage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateClientPackageRequest extends FormRequest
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
            // Package fields
            'service_package_id' => ['sometimes', 'required', 'exists:service_packages,id'],
            // Casket upgrade — only for a higher-value casket than the one included
            'casket_id' => ['nullable', 'integer', 'exists:caskets,id'],
            'installment_term' => ['nullable', 'integer', 'min:1'],
            'payment_frequency' => [
                'sometimes',
                'required',
                Rule::in(['monthly', 'one_time_payment']),
            ],
            'payment_start_date' => ['sometimes', 'required', 'date'],

            // Beneficiaries
            'beneficiary' => ['nullable', 'array'],
            'beneficiary.id' => ['nullable', 'exists:beneficiaries,id'],
            'beneficiary.name' => ['required_with:beneficiary', 'string', 'max:255'],
            'beneficiary.beneficiary_birthdate' => ['required_with:beneficiary', 'date', 'before:today'],
            'beneficiary.beneficiary_relationship' => ['required_with:beneficiary', 'string', 'max:100'],
        ];
    }

    /**
     * A casket upgrade must replace the package's current casket with a more
     * expensive one — the client pays the difference.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $this->validateCasketUpgrade($v);
        });
    }

    /**
     * The upgraded casket must be pricier than the package's current casket
     * (the one carried on the client package, falling back to the service
     * package's included casket).
     */
    private function validateCasketUpgrade(Validator $v): void
    {
        if (! $this->filled('casket_id')) {
            return;
        }

        $package = ClientPackage::with(['casket', 'servicePackage.casket'])
            ->find($this->route('id'));

        $newCasket = Casket::find($this->input('casket_id'));

        if (! $package || ! $newCasket) {
            return;
        }

        // Did the service package actually change? The edit form always
        // sends the field, so compare against the current value.
        $servicePackageChanged = $this->filled('service_package_id')
            && (int) $this->input('service_package_id') !== (int) $package->service_package_id;

        // The base price is the (possibly new) service package, so the casket
        // being replaced is its included one when the package itself changes;
        // otherwise whatever this client package currently carries.
        $effectiveServicePackage = $servicePackageChanged
            ? ServicePackage::with('casket')->find($this->input('service_package_id'))
            : $package->servicePackage;

        $currentCasket = $servicePackageChanged
            ? $effectiveServicePackage?->casket
            : ($package->casket ?? $effectiveServicePackage?->casket);

        // Keeping the casket the package already carries is a no-op, not an
        // upgrade. The edit form always echoes the current casket back, so
        // without this guard every save of an upgraded package would fail.
        if ($currentCasket && (int) $newCasket->id === (int) $currentCasket->id) {
            return;
        }

        if ($currentCasket && (float) $newCasket->price <= (float) $currentCasket->price) {
            $v->errors()->add(
                'casket_id',
                'The upgraded casket must be more expensive than the casket included in the package.'
            );
        }
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'beneficiary.beneficiary_birthdate.before' => 'Beneficiary birthdate must be before today.',
            'payment_end_date.after' => 'Payment end date must be after payment start date.',
            'service_end_date.after' => 'Service end date must be after service start date.',

            'casket_id.integer' => 'The selected casket is invalid.',
            'casket_id.exists' => 'The selected casket does not exist.',
        ];
    }
}
