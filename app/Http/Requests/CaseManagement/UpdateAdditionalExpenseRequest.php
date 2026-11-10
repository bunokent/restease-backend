<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAdditionalExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Partial update of a recorded additional expense. Flipping `status`
     * is what marks it paid (or unpaid again).
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'type' => ['sometimes', 'in:cremation,other'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:unpaid,paid'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.string' => 'The expense name must be a valid text.',
            'name.max' => 'The expense name must not exceed 255 characters.',

            'description.string' => 'The description must be a valid text.',
            'description.max' => 'The description must not exceed 2000 characters.',

            'type.in' => 'The expense type must be either cremation or other.',

            'amount.numeric' => 'The amount must be a number.',
            'amount.min' => 'The amount must not be negative.',

            'status.in' => 'The status must be either unpaid or paid.',
        ];
    }
}
