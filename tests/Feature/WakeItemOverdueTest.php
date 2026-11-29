<?php

use App\Enums\RoleName;
use App\Models\FuneralCaseEquipmentDispatch;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Notifications\WakeItemOverdueNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Roles/users for the three roles involved, plus one case with a wake item,
 * a non-wake item, and a second detail of the wake item.
 *
 * @return array<string, string>
 */
function seedWakeOverdueFixture(): array
{
    $roleIds = [];
    foreach ([RoleName::Admin, RoleName::PropertyCustodian, RoleName::Frontdesk] as $role) {
        $roleIds[$role->value] = DB::table('roles')->insertGetId([
            'name' => $role->value,
            'display_name' => $role->displayName(),
            'created_at' => now(),
        ]);
    }

    $makeUser = function (string $role) use ($roleIds): string {
        $userId = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $userId,
            'email' => $role.'-'.Str::random(8).'@example.test',
            'active_role' => $role,
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $roleIds[$role],
            'default' => true,
        ]);

        return $userId;
    };

    $casketId = DB::table('caskets')->insertGetId([
        'type' => 'Wood',
        'color' => 'Brown',
        'size' => 'Standard',
        'price' => 1000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $packageId = DB::table('service_packages')->insertGetId([
        'casket_id' => $casketId,
        'name' => 'Package',
        'description' => 'Test package',
        'available_payment_frequencies' => json_encode(['one_time_payment']),
        'price' => 1000,
        'base_price' => 1000,
        'created_at' => now(),
    ]);

    $clientId = (string) Str::uuid();
    DB::table('clients')->insert([
        'id' => $clientId,
        'f_name' => 'Test',
        'l_name' => 'Client',
        'sex' => 'male',
        'dob' => '1990-01-01',
        'address' => 'Test address',
        'contact_number' => '09123456789',
        'civil_status' => 'single',
        'created_at' => now(),
    ]);

    $clientPackageId = DB::table('client_packages')->insertGetId([
        'client_id' => $clientId,
        'service_package_id' => $packageId,
        'quantity' => 1,
        'created_at' => now(),
    ]);

    $profileId = (string) Str::uuid();
    DB::table('deceased_profiles')->insert([
        'id' => $profileId,
        'client_id' => $clientId,
        'f_name' => 'Test',
        'l_name' => 'Deceased',
        'sex' => 'male',
        'created_at' => now(),
    ]);

    $caseId = (string) Str::uuid();
    DB::table('funeral_cases')->insert([
        'id' => $caseId,
        'deceased_profile_id' => $profileId,
        'client_package_id' => $clientPackageId,
        'case_number' => 'FC-WAKE-OVERDUE',
        'wake_start_date' => '2026-09-01',
        'interment_date' => '2026-09-05',
        'interment_type' => 'burial',
        'address' => 'Test address',
        'status' => 'completed',
        'created_at' => now(),
    ]);

    $makeDetail = function (bool $isWakeItem, string $description) {
        $itemId = (string) Str::uuid();
        DB::table('items')->insert([
            'id' => $itemId,
            'name' => $description.' '.Str::random(5),
            'type' => 'standard',
            'unit' => 'piece',
            'is_wake_item' => $isWakeItem,
            'created_at' => now(),
        ]);

        $detailId = (string) Str::uuid();
        DB::table('item_details')->insert([
            'id' => $detailId,
            'item_id' => $itemId,
            'item_number' => 'DET-'.Str::random(6),
            'description' => $description,
            'rop' => 1,
            'stock' => 10,
        ]);

        return $detailId;
    };

    return [
        'case_id' => $caseId,
        'wake_detail_id' => $makeDetail(true, 'Wake Chair'),
        'wake_partial_detail_id' => $makeDetail(true, 'Wake Table'),
        'wake_recent_detail_id' => $makeDetail(true, 'Wake Stand'),
        'wake_returned_detail_id' => $makeDetail(true, 'Wake Cushion'),
        'non_wake_detail_id' => $makeDetail(false, 'Non-wake Item'),
        'admin_user_id' => $makeUser(RoleName::Admin->value),
        'pc_user_id' => $makeUser(RoleName::PropertyCustodian->value),
        'frontdesk_user_id' => $makeUser(RoleName::Frontdesk->value),
    ];
}

/**
 * @return string dispatch id
 */
function seedWakeDispatch(
    array $fixture,
    string $detailId,
    string $status,
    int $daysAgo,
    float $quantityReturned = 0
): string {
    $dispatchId = (string) Str::uuid();

    DB::table('funeral_case_equipment_dispatches')->insert([
        'id' => $dispatchId,
        'funeral_case_id' => $fixture['case_id'],
        'item_detail_id' => $detailId,
        'quantity' => 2,
        'quantity_returned' => $quantityReturned,
        'status' => $status,
        'dispatched_at' => now()->subDays($daysAgo),
        'created_at' => now(),
    ]);

    return $dispatchId;
}

it('flags only overdue wake items and notifies admins and custodians with a link to the case', function () {
    $fixture = seedWakeOverdueFixture();

    SystemSetting::set(WakeItemOverdueNotification::SETTING_KEY, '40');

    $overdue = seedWakeDispatch($fixture, $fixture['wake_detail_id'], FuneralCaseEquipmentDispatch::STATUS_DISPATCHED, 45);
    $overduePartial = seedWakeDispatch($fixture, $fixture['wake_partial_detail_id'], FuneralCaseEquipmentDispatch::STATUS_PARTIALLY_RETURNED, 50, 1);
    $recent = seedWakeDispatch($fixture, $fixture['wake_recent_detail_id'], FuneralCaseEquipmentDispatch::STATUS_DISPATCHED, 5);
    $returned = seedWakeDispatch($fixture, $fixture['wake_returned_detail_id'], FuneralCaseEquipmentDispatch::STATUS_RETURNED, 60, 2);
    $nonWake = seedWakeDispatch($fixture, $fixture['non_wake_detail_id'], FuneralCaseEquipmentDispatch::STATUS_DISPATCHED, 45);

    Artisan::call('wake-items:check-overdue');

    // Two overdue items on the same case = one notification per recipient role (admin, PC, frontdesk).
    expect(DB::table('notifications')->count())->toBe(3);

    expect(DB::table('notifications')
        ->where('user_id', $fixture['admin_user_id'])
        ->where('type', WakeItemOverdueNotification::TYPE)
        ->where('link', '/admin/wake-schedule/'.$fixture['case_id'])
        ->count())->toBe(1);

    expect(DB::table('notifications')
        ->where('user_id', $fixture['pc_user_id'])
        ->where('type', WakeItemOverdueNotification::TYPE)
        ->where('link', '/pc/wake-schedule/'.$fixture['case_id'])
        ->count())->toBe(1);

    expect(DB::table('notifications')
        ->where('user_id', $fixture['frontdesk_user_id'])
        ->where('type', WakeItemOverdueNotification::TYPE)
        ->where('link', '/frontdesk/wake-schedule/'.$fixture['case_id'])
        ->count())->toBe(1);

    foreach ([$overdue, $overduePartial] as $id) {
        expect(FuneralCaseEquipmentDispatch::findOrFail($id)->wake_overdue_notified_at)->not->toBeNull();
    }

    foreach ([$recent, $returned, $nonWake] as $id) {
        expect(FuneralCaseEquipmentDispatch::findOrFail($id)->wake_overdue_notified_at)->toBeNull();
    }
});

it('re-notifies still-out items daily but not twice on the same day', function () {
    $fixture = seedWakeOverdueFixture();

    SystemSetting::set(WakeItemOverdueNotification::SETTING_KEY, '40');
    seedWakeDispatch($fixture, $fixture['wake_detail_id'], FuneralCaseEquipmentDispatch::STATUS_DISPATCHED, 45);

    Artisan::call('wake-items:check-overdue');
    expect(DB::table('notifications')->count())->toBe(3);

    // Rerunning the command on the same day must not duplicate the alert.
    Artisan::call('wake-items:check-overdue');
    expect(DB::table('notifications')->count())->toBe(3);

    // Simulate yesterday's alert: the next daily run should ping again.
    FuneralCaseEquipmentDispatch::query()
        ->update(['wake_overdue_notified_at' => now()->subDay()]);

    Artisan::call('wake-items:check-overdue');
    // 3 notifications from first run + 0 from same-day rerun + 3 from re-notify run = 6 total.
    expect(DB::table('notifications')->count())->toBe(6);
    expect(FuneralCaseEquipmentDispatch::first()->wake_overdue_notified_at->toDateString())
        ->toBe(now()->toDateString());
});

it('re-checks still-out items after the day limit is tightened', function () {
    $fixture = seedWakeOverdueFixture();

    SystemSetting::set(WakeItemOverdueNotification::SETTING_KEY, '40');
    seedWakeDispatch($fixture, $fixture['wake_detail_id'], FuneralCaseEquipmentDispatch::STATUS_DISPATCHED, 20);

    Artisan::call('wake-items:check-overdue');
    expect(DB::table('notifications')->count())->toBe(0);

    // Saving a new limit through the settings endpoint clears the marker so
    // the item is evaluated against the tighter threshold.
    $this->actingAs(User::findOrFail($fixture['admin_user_id']))
        ->patchJson('/api/system-settings/'.WakeItemOverdueNotification::SETTING_KEY, [
            'value' => '10',
        ])
        ->assertOk();

    expect(SystemSetting::get(WakeItemOverdueNotification::SETTING_KEY))->toBe('10');
    expect(FuneralCaseEquipmentDispatch::query()->whereNotNull('wake_overdue_notified_at')->count())->toBe(0);

    Artisan::call('wake-items:check-overdue');
    expect(DB::table('notifications')->count())->toBe(3);
});

it('rejects invalid day limits', function () {
    $fixture = seedWakeOverdueFixture();

    foreach (['abc', '0', '-3', '1.5'] as $value) {
        $this->actingAs(User::findOrFail($fixture['admin_user_id']))
            ->patchJson('/api/system-settings/'.WakeItemOverdueNotification::SETTING_KEY, [
                'value' => $value,
            ])
            ->assertUnprocessable();
    }
});
