<?php

namespace App\Http\Requests\HRIS;

use App\Enums\RoleName;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePayRateRequest extends FormRequest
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
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->whereIn('name', RoleName::payrollRoles())],
            'casket_id' => ['sometimes', 'nullable', 'integer', 'exists:caskets,id'],
            'day_rate' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'night_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }

    /**
     * Manufacturing rates must name a casket; a driver rate must not.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $roleName = Role::whereKey($this->input('role_id'))->value('name');

            if ($roleName !== null && RoleName::isManufacturingRole($roleName)) {
                if ($this->input('casket_id') === null || $this->input('casket_id') === '') {
                    $validator->errors()->add('casket_id', 'A casket is required for manufacturing pay rates.');
                }

                return;
            }

            if ($this->input('casket_id') !== null && $this->input('casket_id') !== '') {
                $validator->errors()->add('casket_id', 'Only manufacturing pay rates are tied to a casket.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'role_id.exists' => 'The selected role is not eligible for task-based payroll.',
            'day_rate.required' => 'The day rate field is required.',
            'effective_from.required' => 'The effective from field is required.',
            'effective_to.after_or_equal' => 'The effective to date must be on or after the effective from date.',
        ];
    }
}
