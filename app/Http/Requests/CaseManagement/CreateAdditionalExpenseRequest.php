<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;

class CreateAdditionalExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A new additional expense defaults to "unpaid"; an expense that was
     * settled on the spot may be recorded with its status already set.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['nullable', 'in:cremation,other'],
            'amount' => ['required', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:unpaid,paid'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'The expense name is required.',
            'name.string' => 'The expense name must be a valid text.',
            'name.max' => 'The expense name must not exceed 255 characters.',

            'description.string' => 'The description must be a valid text.',
            'description.max' => 'The description must not exceed 2000 characters.',

            'amount.required' => 'The amount is required.',
            'amount.numeric' => 'The amount must be a number.',
            'amount.min' => 'The amount must not be negative.',

            'status.in' => 'The status must be either unpaid or paid.',
        ];
    }
}
