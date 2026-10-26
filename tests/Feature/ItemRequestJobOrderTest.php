<?php

use App\Enums\RoleName;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemDetail;
use App\Models\ManufacturedCasket;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Create a user plus the employee row that request/item flows rely on.
 *
 * @return array{0: User, 1: Employee}
 */
function makeJobOrderTestUser(string $role): array
{
    $user = User::create([
        'email' => 'job-order-'.$role.'-'.Str::lower(Str::random(8)).'@example.test',
        'password' => bcrypt('password'),
        'active_role' => $role,
        'active_role_display' => ucfirst($role),
    ]);

    $employee = Employee::create([
        'user_id' => $user->id,
        'code' => 'EMP-'.Str::upper(Str::random(6)),
        'f_name' => 'Test',
        'l_name' => 'Worker',
        'm_name' => 'Middle',
        'sex' => 'male',
        'dob' => '1990-01-01',
        'civil_status' => 'single',
        'contact_number' => '+639000000000',
        'address' => 'Test address',
    ]);

    return [$user, $employee];
}

/**
 * Create a casket request and its manufactured casket, optionally assigning
 * the job order to an employee through the given manufacturing role.
 *
 * @return array{0: CasketRequest, 1: ManufacturedCasket}
 */
function makeJobOrderTestJobOrder(Employee $assignee, string $role, ?string $status = null): array
{
    $casket = Casket::create([
        'type' => 'Wood',
        'color' => 'Brown',
        'size' => 'Standard',
        'price' => 1000,
        'stock' => 0,
        'is_purchasable' => false,
    ]);

    $casketRequest = CasketRequest::create([
        'casket_id' => $casket->id,
        'deadline' => now()->addDays(10)->toDateString(),
    ]);

    $assignment = match ($role) {
        RoleName::Carpenter->value => ['created_by' => $assignee->id],
        RoleName::Painter->value => ['painted_by' => $assignee->id],
        RoleName::Designer->value => ['designed_by' => $assignee->id],
        default => [],
    };

    $roleStatus = match ($role) {
        RoleName::Carpenter->value => ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
        RoleName::Painter->value => ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
        RoleName::Designer->value => ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
        default => ManufacturedCasket::STATUS_PENDING,
    };

    $manufactured = ManufacturedCasket::create([
        'casket_request_id' => $casketRequest->id,
        'serial_num' => 'SN-'.Str::upper(Str::random(8)),
        'status' => $status ?? $roleStatus,
        ...$assignment,
    ]);

    return [$casketRequest, $manufactured];
}

function makeJobOrderTestItemDetail(): ItemDetail
{
    $item = Item::create([
        'name' => 'Item '.Str::random(8),
        'type' => 'standard',
        'unit' => 'pc',
    ]);

    return ItemDetail::create([
        'item_id' => $item->id,
        'item_number' => 'IN-'.Str::upper(Str::random(8)),
        'description' => 'Description '.Str::random(8),
    ]);
}

function makeJobOrderTestRequest(Employee $employee, string $role): Request
{
    return Request::create([
        'employee_id' => $employee->id,
        'request_number' => 'REQ-'.Str::upper(Str::random(8)),
        'emp_role' => $role,
        'status' => 'pending',
    ]);
}

it('links a job order to an item request created by a carpenter', function () {
    [$user, $employee] = makeJobOrderTestUser(RoleName::Carpenter->value);
    [$casketRequest, $manufactured] = makeJobOrderTestJobOrder($employee, RoleName::Carpenter->value);
    $detail = makeJobOrderTestItemDetail();

    $response = $this->postJson('/api/item-request/create', [
        'user_id' => $user->id,
        'emp_role' => RoleName::Carpenter->value,
        'items' => [[
            'item_detail_id' => $detail->id,
            'quantity' => 2,
            'reason' => 'For the job order',
            'needed_at' => now()->addDays(3)->toDateString(),
            'casket_request_id' => $casketRequest->id,
        ]],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.request_items.0.casket_request_id', $casketRequest->id)
        ->assertJsonPath('data.request_items.0.job_order.serial_num', $manufactured->serial_num)
        ->assertJsonPath('data.request_items.0.job_order.casket_name', 'Brown Wood Casket');

    $this->assertDatabaseHas('request_items', [
        'request_id' => $response->json('data.id'),
        'casket_request_id' => $casketRequest->id,
    ]);
});

it('rejects a job order link from a non-manufacturing requester on create', function () {
    [$user, $employee] = makeJobOrderTestUser(RoleName::Admin->value);
    [$casketRequest] = makeJobOrderTestJobOrder($employee, RoleName::Admin->value);
    $detail = makeJobOrderTestItemDetail();

    $response = $this->postJson('/api/item-request/create', [
        'user_id' => $user->id,
        'emp_role' => RoleName::Admin->value,
        'items' => [[
            'item_detail_id' => $detail->id,
            'quantity' => 1,
            'needed_at' => now()->addDays(3)->toDateString(),
            'casket_request_id' => $casketRequest->id,
        ]],
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.casket_request_id');
});

it('links a job order when a painter adds an item to an existing request', function () {
    [, $employee] = makeJobOrderTestUser(RoleName::Painter->value);
    [$casketRequest, $manufactured] = makeJobOrderTestJobOrder($employee, RoleName::Painter->value);
    $detail = makeJobOrderTestItemDetail();
    $request = makeJobOrderTestRequest($employee, RoleName::Painter->value);

    $response = $this->postJson("/api/item-request/add/{$request->id}", [
        'item_detail_id' => $detail->id,
        'quantity' => 1,
        'needed_at' => now()->addDays(4)->toDateString(),
        'casket_request_id' => $casketRequest->id,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.casket_request_id', $casketRequest->id)
        ->assertJsonPath('data.job_order.serial_num', $manufactured->serial_num);
});

it('links and clears a job order when a carpenter updates an item', function () {
    [, $employee] = makeJobOrderTestUser(RoleName::Carpenter->value);
    [$casketRequest, $manufactured] = makeJobOrderTestJobOrder($employee, RoleName::Carpenter->value);
    $detail = makeJobOrderTestItemDetail();
    $request = makeJobOrderTestRequest($employee, RoleName::Carpenter->value);

    $item = RequestItem::create([
        'request_id' => $request->id,
        'item_detail_id' => $detail->id,
        'quantity' => 1,
        'status' => 'pending',
        'needed_at' => now()->addDays(2)->toDateString(),
    ]);

    $link = $this->putJson("/api/item-request/update/{$item->id}", [
        'item_detail_id' => $detail->id,
        'quantity' => 3,
        'needed_at' => now()->addDays(2)->toDateString(),
        'casket_request_id' => $casketRequest->id,
    ]);

    $link->assertOk()
        ->assertJsonPath('data.casket_request_id', $casketRequest->id)
        ->assertJsonPath('data.job_order.serial_num', $manufactured->serial_num);

    $this->assertDatabaseHas('request_items', [
        'id' => $item->id,
        'casket_request_id' => $casketRequest->id,
    ]);

    $clear = $this->putJson("/api/item-request/update/{$item->id}", [
        'item_detail_id' => $detail->id,
        'quantity' => 3,
        'needed_at' => now()->addDays(2)->toDateString(),
        'casket_request_id' => null,
    ]);

    $clear->assertOk()
        ->assertJsonPath('data.casket_request_id', null)
        ->assertJsonPath('data.job_order', null);

    $this->assertDatabaseHas('request_items', [
        'id' => $item->id,
        'casket_request_id' => null,
    ]);
});

it('rejects a job order link from a non-manufacturing requester on update', function () {
    [, $employee] = makeJobOrderTestUser(RoleName::Admin->value);
    [$casketRequest] = makeJobOrderTestJobOrder($employee, RoleName::Admin->value);
    $detail = makeJobOrderTestItemDetail();
    $request = makeJobOrderTestRequest($employee, RoleName::Admin->value);

    $item = RequestItem::create([
        'request_id' => $request->id,
        'item_detail_id' => $detail->id,
        'quantity' => 1,
        'status' => 'pending',
        'needed_at' => now()->addDays(2)->toDateString(),
    ]);

    $response = $this->putJson("/api/item-request/update/{$item->id}", [
        'item_detail_id' => $detail->id,
        'quantity' => 1,
        'needed_at' => now()->addDays(2)->toDateString(),
        'casket_request_id' => $casketRequest->id,
    ]);

    $response->assertForbidden();

    $this->assertDatabaseHas('request_items', [
        'id' => $item->id,
        'casket_request_id' => null,
    ]);
});

it('returns only the job orders assigned to the user\'s active manufacturing role', function (string $role) {
    [$user, $employee] = makeJobOrderTestUser($role);
    [$ownRequest, $ownManufactured] = makeJobOrderTestJobOrder($employee, $role);

    [, $otherEmployee] = makeJobOrderTestUser($role);
    makeJobOrderTestJobOrder($otherEmployee, $role);

    $response = $this->getJson("/api/item-request/job-orders/{$user->id}");

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownRequest->id)
        ->assertJsonPath('data.0.manufactured_casket.serial_num', $ownManufactured->serial_num);
})->with([
    'carpenter' => RoleName::Carpenter->value,
    'painter' => RoleName::Painter->value,
    'designer' => RoleName::Designer->value,
]);

it('only shows job orders that are in the accepted state for the active role', function (string $role, string $acceptedStatus, string $otherStatus) {
    [$user, $employee] = makeJobOrderTestUser($role);
    [$acceptedRequest, $acceptedManufactured] = makeJobOrderTestJobOrder($employee, $role, $acceptedStatus);
    makeJobOrderTestJobOrder($employee, $role, $otherStatus);

    $response = $this->getJson("/api/item-request/job-orders/{$user->id}");

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $acceptedRequest->id)
        ->assertJsonPath('data.0.manufactured_casket.serial_num', $acceptedManufactured->serial_num)
        ->assertJsonPath('data.0.manufactured_casket.status', $acceptedStatus);
})->with([
    'carpenter' => [
        RoleName::Carpenter->value,
        ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
        ManufacturedCasket::STATUS_CARPENTED,
    ],
    'painter' => [
        RoleName::Painter->value,
        ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
        ManufacturedCasket::STATUS_PAINTED,
    ],
    'designer' => [
        RoleName::Designer->value,
        ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
        ManufacturedCasket::STATUS_DONE,
    ],
]);

it('forbids non-manufacturing roles from listing job orders', function () {
    [$user] = makeJobOrderTestUser(RoleName::Admin->value);

    $this->getJson("/api/item-request/job-orders/{$user->id}")
        ->assertForbidden();
});
