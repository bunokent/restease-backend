<?php

declare(strict_types=1);

namespace App\Http\Controllers\HRIS;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Models\PayrollSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PayrollSettingController extends ApiController
{
    /**
     * Get the global payroll settings (the night-rate window).
     */
    public function show(): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        return $this->ok('Payroll settings fetched successfully.', PayrollSetting::current());
    }

    /**
     * Update the night-rate window. The window may span midnight, e.g. the
     * default 18:00 → 01:00.
     */
    public function update(Request $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $data = $request->validate([
            'night_starts' => ['required', 'date_format:H:i'],
            'night_ends' => ['required', 'date_format:H:i'],
        ]);

        $setting = PayrollSetting::current();
        $setting->update($data);

        return $this->ok('Payroll settings updated successfully.', $setting->fresh());
    }

    private function canManagePayroll(): bool
    {
        $user = Auth::user();

        return $user !== null
            && ($user->hasRoleName(RoleName::Admin->value) || $user->hasRoleName(RoleName::HRPersonnel->value));
    }
}
