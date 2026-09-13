<?php

declare(strict_types=1);

namespace App\Http\Requests\CasketRequests;

use Illuminate\Foundation\Http\FormRequest;

class RequestProductionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity'     => 'nullable|integer|min:1|max:50',
            'carpenter_id' => 'nullable|uuid|exists:employees,id',
            'painter_id'   => 'nullable|uuid|exists:employees,id',
            'designer_id'  => 'nullable|uuid|exists:employees,id',
            'deadline'     => 'required|date|after:today',
            'custom_size'  => 'nullable|string|max:255',
            'custom_color' => 'nullable|string|max:255',
            'custom_price' => 'nullable|numeric|min:0|max:999999.99',
        ];
    }
}