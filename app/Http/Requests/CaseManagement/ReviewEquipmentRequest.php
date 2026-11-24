<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReviewEquipmentRequest extends FormRequest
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
            'action' => ['required', 'in:approve,changes'],

            // The custodian must choose who physically delivers the items when
            // approving. The controller additionally checks the employee has a
            // driver or rider role.
            'dispatched_by' => [
                'nullable',
                'uuid',
                'exists:employees,id',
                'required_if:action,approve',
            ],

            // Required when requesting changes the custodian explains why.
            'feedback' => [
                'nullable',
                'string',
                'required_if:action,changes',
            ],

            // Optional quantity overrides when requesting changes.
            // A quantity of 0 means the item is removed / canceled.
            'items' => ['nullable', 'array'],
            'items.*.item_detail_id' => ['required_with:items.*.quantity', 'uuid', 'exists:item_details,id'],
            'items.*.quantity' => ['required_with:items.*.item_detail_id', 'numeric', 'gte:0'],
        ];
    }

    /**
     * Custom error messages for the feedback field.
     */
    public function messages(): array
    {
        return [
            'dispatched_by.required_if' => 'Select a driver or rider before approving the dispatch request.',
            'feedback.required_if' => 'Feedback is required when requesting changes.',
        ];
    }
}
