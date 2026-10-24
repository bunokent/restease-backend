<?php

use App\Http\Controllers\ResourceManagement\ChapelController;
use App\Models\Chapel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * Insert the minimal rows a funeral case needs so a chapel reservation can
 * be created directly in the database.
 */
function makeFuneralCaseWithChapel(Chapel $chapel, string $wakeStart, string $interment): string
{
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
        'chapel_id' => $chapel->id,
        'case_number' => 'FC-TEST',
        'wake_start_date' => $wakeStart,
        'interment_date' => $interment,
        'address' => $chapel->address,
        'status' => 'ongoing',
        'created_at' => now(),
    ]);

    return $caseId;
}

function makeChapel(array $overrides = []): Chapel
{
    return Chapel::create(array_merge([
        'name' => 'St. William Chapel',
        'code' => 'SWC-'.Str::upper(Str::random(4)),
        'address' => '123 Chapel Street',
        'price' => 5000,
        'status' => 'available',
    ], $overrides));
}

test('chapels can be listed, created, updated and deleted', function () {
    $existing = makeChapel(['name' => 'Existing Chapel']);

    $this->getJson('/api/chapel')
        ->assertOk()
        ->assertJsonPath('data.chapels.0.name', 'Existing Chapel');

    $create = $this->postJson('/api/chapel/create', [
        'name' => 'New Chapel',
        'code' => 'NEW',
        'address' => '456 New Street',
        'price' => 2500,
        'status' => 'available',
    ]);

    $create->assertCreated()
        ->assertJsonPath('data.chapel.code', 'NEW');

    $id = $create->json('data.chapel.id');

    $this->putJson("/api/chapel/{$id}", [
        'name' => 'Updated Chapel',
        'code' => 'NEW',
        'address' => '789 Updated Street',
        'price' => 3000,
        'status' => 'maintenance',
    ])
        ->assertOk()
        ->assertJsonPath('data.chapel.name', 'Updated Chapel')
        ->assertJsonPath('data.chapel.status', 'maintenance');

    $this->deleteJson("/api/chapel/{$id}")->assertOk();

    expect(Chapel::find($id))->toBeNull();
    expect($existing->fresh())->not->toBeNull();
});

test('available chapels excludes blocked and overlapping chapels', function () {
    $free = makeChapel(['name' => 'Free Chapel', 'code' => 'FREE']);
    $blocked = makeChapel(['name' => 'Blocked Chapel', 'code' => 'BLOCK', 'status' => 'maintenance']);
    $booked = makeChapel(['name' => 'Booked Chapel', 'code' => 'BOOK']);

    makeFuneralCaseWithChapel($booked, '2026-11-05', '2026-11-10');

    $this->getJson('/api/chapel/available?wake_start_date=2026-11-07&interment_date=2026-11-08')
        ->assertOk()
        ->assertJsonCount(1, 'data.chapels')
        ->assertJsonPath('data.chapels.0.id', $free->id);

    // The blocked chapel is never bookable even when the dates are free.
    expect($blocked->fresh()->status)->toBe('maintenance');
});

test('a chapel cannot be booked over an existing reservation', function () {
    $chapel = makeChapel();
    $existingCase = makeFuneralCaseWithChapel($chapel, '2026-11-05', '2026-11-10');

    expect(fn () => ChapelController::assertBookable(
        $chapel,
        '2026-11-10',
        '2026-11-12'
    ))->toThrow(ValidationException::class);

    // Touching dates only at the boundary still overlaps.
    expect(fn () => ChapelController::assertBookable(
        $chapel,
        '2026-11-01',
        '2026-11-05'
    ))->toThrow(ValidationException::class);

    // The case's own reservation is ignored when it is being edited.
    ChapelController::assertBookable(
        $chapel,
        '2026-11-05',
        '2026-11-10',
        $existingCase
    );

    // A non-overlapping span is allowed.
    ChapelController::assertBookable(
        $chapel,
        '2026-11-11',
        '2026-11-12'
    );
});

test('an unavailable chapel cannot be booked', function () {
    $chapel = makeChapel(['status' => 'unavailable']);

    expect(fn () => ChapelController::assertBookable(
        $chapel,
        '2026-12-01',
        '2026-12-03'
    ))->toThrow(ValidationException::class);
});
