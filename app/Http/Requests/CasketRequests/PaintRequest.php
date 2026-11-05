<?php

declare(strict_types=1);

namespace App\Http\Requests\CasketRequests;

use Illuminate\Foundation\Http\FormRequest;

class PaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'painter_id' => 'required|uuid|exists:employees,id',
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ];
    }
}
