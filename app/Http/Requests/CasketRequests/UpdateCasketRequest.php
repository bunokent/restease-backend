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
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'images' => 'nullable|array|max:5',
            'images.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'remove_images' => 'nullable|array',
            'remove_images.*' => 'string',
        ];
    }
}
