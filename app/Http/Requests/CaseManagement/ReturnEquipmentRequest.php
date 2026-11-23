<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReturnEquipmentRequest extends FormRequest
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
     * A return line may carry any mix of good / damaged / lost quantities, as
     * long as at least one of them is present (checked in the controller).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'returns' => ['required', 'array', 'min:1'],
            'returns.*.dispatch_id' => ['required', 'uuid', 'exists:funeral_case_equipment_dispatches,id'],
            'returns.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'returns.*.quantity_damaged' => ['nullable', 'numeric', 'min:0'],
            'returns.*.quantity_lost' => ['nullable', 'numeric', 'min:0'],
            'returns.*.notes' => ['nullable', 'string', 'max:1000'],
            // The driver or rider who brought the units back. Defaults to the
            // dispatch's dispatched_by when omitted.
            'returns.*.returned_by' => ['nullable', 'uuid', 'exists:employees,id'],
        ];
    }
}
