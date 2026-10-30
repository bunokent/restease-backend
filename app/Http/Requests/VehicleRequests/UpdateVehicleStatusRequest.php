<?php

namespace App\Http\Requests\VehicleRequests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVehicleStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => [
                'required',
                Rule::in([
                    'available',
                    'in_use',
                    'maintenance',
                    'inactive',
                ]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'The vehicle status is required.',
            'status.in' => 'The selected status is invalid.',
        ];
    }
}
