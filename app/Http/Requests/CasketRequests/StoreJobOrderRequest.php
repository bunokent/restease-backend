<?php

declare(strict_types=1);

namespace App\Http\Requests\CasketRequests;

use Illuminate\Foundation\Http\FormRequest;

class StoreJobOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'casket_id' => 'required|integer|exists:caskets,id',
            'carpenter_id' => 'required|uuid|exists:employees,id',
            'painter_id' => 'nullable|uuid|exists:employees,id',
            'designer_id' => 'nullable|uuid|exists:employees,id',
            'deadline' => 'required|date|after:today',
            'custom_size' => 'nullable|string|max:255',
            'custom_color' => 'nullable|string|max:255',
            'custom_price' => 'nullable|numeric|min:0|max:999999.99',
        ];
    }

    public function messages(): array
    {
        return [
            'casket_id.required' => 'Please select a casket.',
            'casket_id.exists' => 'The selected casket does not exist.',
            'carpenter_id.required' => 'Please assign a carpenter.',
            'carpenter_id.exists' => 'The selected carpenter does not exist.',
            'deadline.required' => 'Please set a deadline.',
            'deadline.after' => 'The deadline must be a future date.',
        ];
    }
}