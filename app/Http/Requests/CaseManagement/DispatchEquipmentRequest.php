<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DispatchEquipmentRequest extends FormRequest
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
            // Echoed back by the client so a double-submit can be ignored.
            'client_request_id' => ['nullable', 'uuid'],

            // The driver or rider who will physically deliver the equipment.
            'dispatched_by' => ['required', 'uuid', 'exists:employees,id'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.item_detail_id' => ['required', 'uuid', 'exists:item_details,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
