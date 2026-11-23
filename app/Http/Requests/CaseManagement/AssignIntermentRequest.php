<?php

namespace App\Http\Requests\CaseManagement;

use App\Models\Employee;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class AssignIntermentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'driver_id' => [
                'required',
                'uuid',
                'exists:employees,id',
                function ($attribute, $value, $fail) {
                    $driver = Employee::find($value);
                    if (! $driver) {
                        return;
                    }
                    $hasDriverRole = $driver->user && $driver->user->hasRoleName('driver');
                    if (! $hasDriverRole) {
                        $fail('The selected driver must have the Driver role.');
                    }
                    if ($driver->employment_status !== 'active') {
                        $fail('The selected driver is not active.');
                    }
                },
            ],
            'vehicle_id' => [
                'required',
                'integer',
                'exists:vehicles,id',
                function ($attribute, $value, $fail) {
                    $vehicle = Vehicle::find($value);
                    if (! $vehicle) {
                        return;
                    }
                    if (! $vehicle->isAvailable()) {
                        $fail('The selected vehicle is not available.');
                    }
                },
            ],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'driver_id.required' => 'A driver is required.',
            'driver_id.uuid' => 'The selected driver is invalid.',
            'driver_id.exists' => 'The selected driver does not exist.',
            'vehicle_id.required' => 'A vehicle is required.',
            'vehicle_id.uuid' => 'The selected vehicle is invalid.',
            'vehicle_id.exists' => 'The selected vehicle does not exist.',
        ];
    }
}
