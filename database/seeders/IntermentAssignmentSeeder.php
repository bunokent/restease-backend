<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\BodyRetrievalRecord;
use App\Models\Chapel;
use App\Models\ClientPackage;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\IntermentAssignment;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seeds interment assignments for the driver so the driver payroll role has
 * conveyance work alongside the body retrievals.
 *
 * A funeral case is filed for each seeded body retrieval (reusing an unused
 * client package), then a driver + vehicle is assigned to it. Every assignment
 * is dated inside a fixed window — November 1 to November 15, 2026 — matching
 * the body retrievals and the manufacturing tasks. The most recent trips are
 * left open (`assigned`) so the driver's active list has work to show, while
 * the earlier trips are completed and therefore payable.
 *
 * Idempotent: re-running it will not duplicate rows.
 */
class IntermentAssignmentSeeder extends Seeder
{
    /** How many of the most recent trips are left open for the driver. */
    private const ACTIVE_ASSIGNMENTS = 3;

    /** The fixed window the assignments are spread across (inclusive). */
    private string $startDate = '2026-12-01';

    private string $endDate = '2026-12-15';

    /**
     * @throws Throwable
     */
    public function run(): void
    {
        if (IntermentAssignment::query()->exists()) {
            $this->command->info('Interment assignments already seeded; skipping.');

            return;
        }

        $driver = $this->driverEmployee();

        if (! $driver) {
            $this->command->error('No driver found. Please run EmployeeSeeder first.');

            return;
        }

        $assigner = $this->assignerEmployee();

        $start = Carbon::parse($this->startDate)->startOfDay();
        $totalDays = (int) $start->diffInDays(Carbon::parse($this->endDate)->startOfDay());

        // A case always starts from a recorded body retrieval.
        $retrievals = BodyRetrievalRecord::with('deceasedProfile')
            ->whereDoesntHave('funeralCase')
            ->orderBy('retrieved_at')
            ->take($totalDays + 1)
            ->get();

        if ($retrievals->isEmpty()) {
            $this->command->error('No body retrieval records found. Please run BodyRetrievalRecordSeeder first.');

            return;
        }

        $packages = ClientPackage::whereDoesntHave('funeralCase')->get();

        if ($packages->isEmpty()) {
            $this->command->error('No free client packages found. Please run ClientSeeder first.');

            return;
        }

        $vehicles = Vehicle::all();
        $chapels = Chapel::pluck('id');

        $places = [
            'Manila Memorial Park',
            'Loyola Memorial Park',
            'Forest Lake Memorial Park',
            'Heritage Memorial Park',
        ];

        $created = 0;

        DB::transaction(function () use (
            $retrievals, $packages, $vehicles, $chapels, $places, $start, $totalDays, $driver, $assigner, &$created
        ) {
            foreach ($retrievals as $index => $retrieval) {
                $day = $start->copy()->addDays($index);

                // The wake opens a couple of days before the interment; the
                // interment itself lands inside the November window.
                $wakeStart = $day->copy()->subDays(2);

                $profile = $retrieval->deceasedProfile;
                $package = $packages[$index % $packages->count()];

                // Link the deceased to the client that owns the package, when
                // the retrieval left the profile unlinked.
                if ($profile && ! $profile->client_id) {
                    $profile->update(['client_id' => $package->client_id]);
                }

                $funeralCase = FuneralCase::create([
                    'deceased_profile_id' => $retrieval->deceased_profile_id,
                    'body_retrieval_record_id' => $retrieval->id,
                    'client_package_id' => $package->id,
                    'chapel_id' => $chapels->isNotEmpty() ? $chapels->random() : null,
                    'case_number' => 'FC-'.Str::upper(Str::random(8)),
                    'wake_start_date' => $wakeStart->toDateString(),
                    'interment_date' => $day->toDateString(),
                    'interment_time' => '11:00:00',
                    'interment_place' => $places[$index % count($places)],
                    'interment_type' => 'burial',
                    'status' => $index < ($totalDays + 1 - self::ACTIVE_ASSIGNMENTS) ? 'completed' : 'ongoing',
                ]);

                // Filing the case consumes the package, mirroring approval in
                // FuneralCaseController.
                $package->update(['status' => 'used']);

                $isActive = $index >= ($totalDays + 1 - self::ACTIVE_ASSIGNMENTS);
                $vehicle = $vehicles->isNotEmpty() ? $vehicles[$index % $vehicles->count()] : null;

                if (! $vehicle) {
                    continue;
                }

                IntermentAssignment::create([
                    'funeral_case_id' => $funeralCase->id,
                    'driver_id' => $driver->id,
                    'vehicle_id' => $vehicle->id,
                    'assigned_by' => $assigner?->id,
                    'status' => $isActive
                        ? IntermentAssignment::STATUS_ASSIGNED
                        : IntermentAssignment::STATUS_COMPLETED,
                    'assigned_at' => $day->copy()->setTime(8, 0),
                    'picked_up_at' => $isActive ? null : $day->copy()->setTime(9, 0),
                    'in_transit_at' => $isActive ? null : $day->copy()->setTime(9, 30),
                    'completed_at' => $isActive ? null : $day->copy()->setTime(11, 0),
                    'confirmed_by' => $isActive ? null : $driver->id,
                    'completion_notes' => $isActive
                        ? null
                        : 'Seeded interment completed and buried.',
                ]);

                $created++;
            }
        });

        $this->command->info("Seeded {$created} interment assignments from {$this->startDate} to {$this->endDate}.");
    }

    /**
     * The demo driver, or the first employee holding the Driver role.
     */
    private function driverEmployee(): ?Employee
    {
        $user = User::where('email', 'driver@gmail.com')->first();

        if ($user?->employee) {
            return $user->employee;
        }

        $role = Role::where('name', RoleName::Driver->value)->first();

        if (! $role) {
            return null;
        }

        $userIds = DB::table('user_roles')->where('role_id', $role->id)->pluck('user_id');

        return Employee::whereIn('user_id', $userIds)->first();
    }

    /**
     * Whoever files the assignment — the admin, else the frontdesk.
     */
    private function assignerEmployee(): ?Employee
    {
        foreach (['admin@gmail.com', 'frontdesk@gmail.com'] as $email) {
            $user = User::where('email', $email)->first();

            if ($user?->employee) {
                return $user->employee;
            }
        }

        return null;
    }
}
