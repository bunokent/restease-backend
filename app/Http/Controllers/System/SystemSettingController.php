<?php

declare(strict_types=1);

namespace App\Http\Controllers\System;

use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Models\ItemDetail;
use App\Models\SystemSetting;
use App\Support\Notifications\WakeItemOverdueNotification;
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
    public function update(
        Request $request,
        string $key,
        WakeItemOverdueNotification $wakeNotifications
    ): JsonResponse {
        if (! $this->canManageSystem()) {
            return $this->unauthorized();
        }

        $rules = [
            'value' => ['required', 'string'],
        ];

        // When saving predefined dispatch items, validate that the payload is
        // a JSON array of { item_detail_id, quantity } rows where every item
        // exists and is a standard wake item.
        if ($key === 'predefined_dispatch_items') {
            $rules['value'][] = function ($attribute, $value, $fail) {
                $decoded = json_decode($value, true);

                if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                    $fail('The predefined dispatch items must be a valid JSON array.');

                    return;
                }

                $itemDetailIds = [];

                foreach ($decoded as $index => $row) {
                    if (! is_array($row)) {
                        $fail("Row {$index} must be an object.");

                        continue;
                    }

                    $itemDetailId = $row['item_detail_id'] ?? null;
                    $quantity = (float) ($row['quantity'] ?? 1);

                    if (! is_string($itemDetailId) || $itemDetailId === '') {
                        $fail("Row {$index}: item_detail_id is required.");

                        continue;
                    }

                    if (! is_numeric($row['quantity'] ?? null) || $quantity <= 0) {
                        $fail("Row {$index}: quantity must be greater than 0.");

                        continue;
                    }

                    $itemDetailIds[] = $itemDetailId;
                }

                if (count($itemDetailIds) > 0) {
                    $validIds = ItemDetail::with('item')
                        ->whereIn('id', array_unique($itemDetailIds))
                        ->whereHas('item', function ($query) {
                            $query->where('type', ItemType::Standard->value)
                                ->where('is_wake_item', true);
                        })
                        ->pluck('id')
                        ->toArray();

                    $invalidIds = array_diff(array_unique($itemDetailIds), $validIds);

                    foreach ($invalidIds as $invalidId) {
                        $fail("Item {$invalidId} is not a valid wake equipment item.");
                    }
                }
            };
        }

        // The wake-item day limit drives the daily overdue alert, so keep it
        // a sane whole number instead of letting bad values disable the check.
        if ($key === WakeItemOverdueNotification::SETTING_KEY) {
            $rules['value'][] = function ($attribute, $value, $fail) {
                if (filter_var($value, FILTER_VALIDATE_INT) === false
                    || (int) $value < 1
                    || (int) $value > 3650
                ) {
                    $fail('The wake item day limit must be a whole number between 1 and 3650.');
                }
            };
        }

        $data = $request->validate($rules);

        $previousValue = SystemSetting::get($key);

        SystemSetting::set($key, $data['value']);

        // Re-evaluate items against the new threshold; otherwise an already
        // flagged item would never be re-notified under a tighter limit.
        if ($key === WakeItemOverdueNotification::SETTING_KEY
            && (string) $previousValue !== (string) $data['value']
        ) {
            $wakeNotifications->resetNotifiedFlags();
        }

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
