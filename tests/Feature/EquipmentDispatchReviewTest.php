<?php

use App\Enums\RoleName;
use App\Http\Controllers\CaseManagement\FuneralCaseController;
use App\Models\FuneralCase;
use App\Models\ItemDetail;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Minimal database fixture for the custodian dispatch-review flow: one
 * ongoing case, one wake item with stock, and employees for each role.
 *
 * @return array<string, string>
 */
function seedDispatchReviewFixture(float $stock = 5): array
{
    $roleIds = [];
    foreach ([RoleName::PropertyCustodian, RoleName::Driver] as $role) {
        $roleIds[$role->value] = DB::table('roles')->insertGetId([
            'name' => $role->value,
            'display_name' => $role->displayName(),
            'created_at' => now(),
        ]);
    }

    $makeEmployee = function (string $role) use ($roleIds): array {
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

        $employeeId = (string) Str::uuid();
        DB::table('employees')->insert([
            'id' => $employeeId,
            'user_id' => $userId,
            'code' => strtoupper($role).'-'.Str::random(6),
            'employment_status' => 'active',
            'f_name' => ucfirst($role),
            'l_name' => 'Staff',
            'm_name' => 'A',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'civil_status' => 'single',
            'contact_number' => '09123456789',
            'address' => 'Test address',
            'created_at' => now(),
        ]);

        return ['user_id' => $userId, 'employee_id' => $employeeId];
    };

    $custodian = $makeEmployee(RoleName::PropertyCustodian->value);
    $driver = $makeEmployee(RoleName::Driver->value);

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
        'case_number' => 'FC-DISPATCH-TEST',
        'wake_start_date' => '2026-11-25',
        'interment_date' => '2026-11-27',
        'interment_type' => 'burial',
        'address' => 'Test address',
        'status' => 'ongoing',
        'created_at' => now(),
    ]);

    $itemId = (string) Str::uuid();
    DB::table('items')->insert([
        'id' => $itemId,
        'name' => 'Test Chair '.Str::random(6),
        'type' => 'standard',
        'unit' => 'piece',
        'is_wake_item' => true,
        'created_at' => now(),
    ]);

    $itemDetailId = (string) Str::uuid();
    DB::table('item_details')->insert([
        'id' => $itemDetailId,
        'item_id' => $itemId,
        'item_number' => 'DET-'.Str::random(6),
        'description' => 'Test chair detail '.Str::random(6),
        'rop' => 1,
        'stock' => $stock,
    ]);

    return [
        'case_id' => $caseId,
        'item_detail_id' => $itemDetailId,
        'custodian_user_id' => $custodian['user_id'],
        'custodian_employee_id' => $custodian['employee_id'],
        'driver_employee_id' => $driver['employee_id'],
    ];
}

/**
 * @return array{0: string, 1: string}
 */
function seedPendingDispatch(array $fixture, float $quantity = 2): array
{
    $dispatchId = (string) Str::uuid();

    DB::table('funeral_case_equipment_dispatches')->insert([
        'id' => $dispatchId,
        'funeral_case_id' => $fixture['case_id'],
        'item_detail_id' => $fixture['item_detail_id'],
        'quantity' => $quantity,
        'status' => 'pending',
        'dispatched_by' => null,
        'dispatched_at' => null,
        'client_request_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$dispatchId, $fixture['item_detail_id']];
}

test('custodian approval assigns the chosen deliverer and deducts stock', function () {
    $fixture = seedDispatchReviewFixture();
    [$dispatchId, $itemDetailId] = seedPendingDispatch($fixture);

    $this->actingAs(User::find($fixture['custodian_user_id']))
        ->postJson("/api/case/{$fixture['case_id']}/equipment/pending/review", [
            'action' => 'approve',
            'feedback' => null,
            'dispatched_by' => $fixture['driver_employee_id'],
        ])
        ->assertOk()
        ->assertJsonPath('data.action', 'approve')
        ->assertJsonPath('data.reviewed_dispatches', 1);

    $this->assertDatabaseHas('funeral_case_equipment_dispatches', [
        'id' => $dispatchId,
        'status' => 'dispatched',
        'quantity' => 2,
        'dispatched_by' => $fixture['driver_employee_id'],
        'reviewed_by' => $fixture['custodian_employee_id'],
    ]);
    $this->assertNotNull(DB::table('funeral_case_equipment_dispatches')->find($dispatchId)->dispatched_at);
    $this->assertDatabaseHas('funeral_case_equipment_dispatch_histories', [
        'dispatch_id' => $dispatchId,
        'quantity' => 2,
        'dispatched_by' => $fixture['driver_employee_id'],
    ]);

    expect((float) ItemDetail::find($itemDetailId)->stock)->toBe(3.0);
});

test('approval requires a deliverer and changes nothing when validation fails', function () {
    $fixture = seedDispatchReviewFixture();
    [$dispatchId, $itemDetailId] = seedPendingDispatch($fixture);

    $this->actingAs(User::find($fixture['custodian_user_id']))
        ->postJson("/api/case/{$fixture['case_id']}/equipment/pending/review", [
            'action' => 'approve',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('dispatched_by');

    $this->assertDatabaseHas('funeral_case_equipment_dispatches', [
        'id' => $dispatchId,
        'status' => 'pending',
        'dispatched_by' => null,
    ]);
    expect((float) ItemDetail::find($itemDetailId)->stock)->toBe(5.0);
    expect(DB::table('funeral_case_equipment_dispatch_histories')->count())->toBe(0);
});

test('requesting changes records feedback and quantity overrides without moving stock', function () {
    $fixture = seedDispatchReviewFixture();
    [$dispatchId, $itemDetailId] = seedPendingDispatch($fixture);

    $this->actingAs(User::find($fixture['custodian_user_id']))
        ->postJson("/api/case/{$fixture['case_id']}/equipment/pending/review", [
            'action' => 'changes',
            'feedback' => 'Please send three instead.',
            'items' => [
                ['item_detail_id' => $itemDetailId, 'quantity' => 3],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.action', 'changes');

    $this->assertDatabaseHas('funeral_case_equipment_dispatches', [
        'id' => $dispatchId,
        'status' => 'pending',
        'quantity' => 3,
        'custodian_feedback' => 'Please send three instead.',
        'reviewed_by' => $fixture['custodian_employee_id'],
        'dispatched_by' => null,
    ]);
    expect((float) ItemDetail::find($itemDetailId)->stock)->toBe(5.0);
    expect(DB::table('funeral_case_equipment_dispatch_histories')->count())->toBe(0);
});

test('direct dispatch cannot bypass a pending custodian review', function () {
    $fixture = seedDispatchReviewFixture();
    [$dispatchId, $itemDetailId] = seedPendingDispatch($fixture);

    $this->actingAs(User::find($fixture['custodian_user_id']))
        ->postJson("/api/case/{$fixture['case_id']}/equipment/dispatch", [
            'dispatched_by' => $fixture['driver_employee_id'],
            'items' => [
                ['item_detail_id' => $itemDetailId, 'quantity' => 1],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.item_detail_id');

    $this->assertDatabaseHas('funeral_case_equipment_dispatches', [
        'id' => $dispatchId,
        'status' => 'pending',
    ]);
    expect((float) ItemDetail::find($itemDetailId)->stock)->toBe(5.0);
});

test('predefined dispatch settings seed pending requests with configured quantities', function () {
    $fixture = seedDispatchReviewFixture();

    SystemSetting::set('predefined_dispatch_items', json_encode([
        [
            'item_detail_id' => $fixture['item_detail_id'],
            'quantity' => 4,
        ],
    ]));

    $method = new ReflectionMethod(FuneralCaseController::class, 'autoCreateEquipmentDispatchRequest');
    $method->invoke(app(FuneralCaseController::class), FuneralCase::find($fixture['case_id']));

    $this->assertDatabaseHas('funeral_case_equipment_dispatches', [
        'funeral_case_id' => $fixture['case_id'],
        'item_detail_id' => $fixture['item_detail_id'],
        'quantity' => 4,
        'status' => 'pending',
        'dispatched_by' => null,
    ]);
    expect((float) ItemDetail::find($fixture['item_detail_id'])->stock)->toBe(5.0);
});
