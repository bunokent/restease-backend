<?php

declare(strict_types=1);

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
            'type'  => 'sometimes|string|max:255',
            'color' => 'sometimes|string|max:255',
            'size'  => 'sometimes|string|max:255',
            'price' => 'sometimes|numeric|min:0|max:999999.99',
        ];
    }
}