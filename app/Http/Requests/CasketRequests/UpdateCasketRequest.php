<?php

namespace App\Http\Requests\CasketRequests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCasketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'sometimes|string|max:255',
            'color' => 'sometimes|string|max:255',
            'size' => 'sometimes|string|max:255',
            'price' => 'sometimes|numeric|min:0',
            'mfg_point' => 'nullable|integer|min:0',
            'is_purchasable' => 'sometimes|boolean',
        ];
    }
}
