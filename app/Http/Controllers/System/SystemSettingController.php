<?php

declare(strict_types=1);

namespace App\Http\Controllers\System;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Models\SystemSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SystemSettingController extends ApiController
{
    /**
     * Get a system setting value by key.
     */
    public function show(string $key): JsonResponse
    {
        if (! $this->canManageSystem()) {
            return $this->unauthorized();
        }

        $value = SystemSetting::get($key);

        return $this->ok('Setting fetched successfully.', [
            'key' => $key,
            'value' => $value,
        ]);
    }

    /**
     * Update a system setting value by key.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        if (! $this->canManageSystem()) {
            return $this->unauthorized();
        }

        $data = $request->validate([
            'value' => ['required', 'string'],
        ]);

        SystemSetting::set($key, $data['value']);

        return $this->ok('Setting updated successfully.', [
            'key' => $key,
            'value' => SystemSetting::get($key),
        ]);
    }

    private function canManageSystem(): bool
    {
        $user = Auth::user();

        return $user !== null
            && $user->hasRoleName(RoleName::Admin->value);
    }
}
