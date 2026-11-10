<?php

namespace App\Http\Requests\CaseManagement;

use App\Enums\RoleName;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class AssignEmbalmerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user
            && in_array($user->active_role ?? '', [
                RoleName::Admin->value,
                RoleName::Frontdesk->value,
            ], true);
    }

    public function rules(): array
    {
        return [
            'embalmer_id' => [
                'nullable',
                'uuid',
                'exists:employees,id',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'embalmer_id.uuid' => 'The embalmer must be a valid employee.',
            'embalmer_id.exists' => 'The selected embalmer does not exist.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $embalmerId = $this->validated('embalmer_id') ?? null;

            if ($embalmerId === null) {
                return;
            }

            $employee = Employee::with('user.roles')->find($embalmerId);
            if (! $employee) {
                $validator->errors()->add(
                    'embalmer_id',
                    'The selected embalmer does not exist.'
                );

                return;
            }

            if (! $employee->user?->roles->contains('name', RoleName::Embalmer->value)) {
                $validator->errors()->add(
                    'embalmer_id',
                    'The selected employee is not an embalmer.'
                );
            }
        });
    }
}
