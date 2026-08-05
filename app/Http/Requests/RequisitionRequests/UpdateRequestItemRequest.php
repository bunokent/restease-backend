<?php

namespace App\Http\Requests\RequisitionRequests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequestItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'uuid', 'exists:items,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'approved',
                    'declined',
                    'completed',
                ]),
            ],
            'reason' => ['nullable', 'string', 'max:255'],
            'needed_at' => ['nullable', 'date'],
        ];
    }
}
