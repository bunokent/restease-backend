<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\BodyRetrievalRecord;
use App\Models\Client;
use App\Models\DeceasedProfile;
use App\Models\Employee;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Seeds finished body retrievals for the drivers so the driver payroll role has
 * work to be paid for.
 *
 * Each retrieval needs a deceased profile. The finish times are spread over the
 * last few weeks and alternate between day and night shifts so both driver pay
 * rates can be exercised.
 */
class BodyRetrievalRecordSeeder extends Seeder
{
    /**
     * How many days back the retrievals are spread over.
     */
    private int $days = 21;

    /**
     * @throws Throwable
     */
    public function run(): void
    {
        $drivers = $this->employeesWithRole(RoleName::Driver->value);

        if ($drivers->isEmpty()) {
            $this->command->error('No drivers found. Please run EmployeeSeeder first.');

            return;
        }

        if (BodyRetrievalRecord::where('notes', 'like', 'Seeded sample%')->exists()) {
            $this->command->info('Body retrieval sample data is already present; skipping.');

            return;
        }

        $clientIds = Client::query()->pluck('id');
        $places = [
            "St. Luke's Medical Center",
            'City General Hospital',
            'Provincial Morgue',
            'Home residence',
        ];

        $created = 0;

        DB::transaction(function () use ($drivers, $clientIds, $places, &$created) {
            for ($i = 0; $i < $this->days; $i++) {
                $driver = $drivers->random();

                $profile = DeceasedProfile::create([
                    'client_id' => $clientIds->isNotEmpty() ? $clientIds->random() : null,
                    'f_name' => fake()->firstName(),
                    'l_name' => fake()->lastName(),
                    'sex' => fake()->randomElement(['male', 'female']),
                    'dob' => fake()->dateTimeBetween('-90 years', '-18 years')->format('Y-m-d'),
                    'place_of_death' => fake()->randomElement($places),
                    'informant_name' => fake()->name(),
                    'phone_number' => '+639'.fake()->numerify('#########'),
                ]);

                // Every third retrieval finishes at night to hit the night rate.
                $arrivedAt = $this->moment($i, $i % 3 === 0 ? rand(19, 23) : rand(7, 16));

                BodyRetrievalRecord::create([
                    'deceased_profile_id' => $profile->id,
                    'hospital_or_morgue' => fake()->randomElement($places),
                    'driver_id' => $driver->id,
                    'retrieved_at' => $this->clamp($arrivedAt->copy()->subHours(2)),
                    'arrived_at' => $arrivedAt,
                    'death_certificate_received' => $i % 2 === 0,
                    'death_certificate_received_at' => $i % 2 === 0 ? $arrivedAt->copy() : null,
                    'created_by' => $driver->id,
                    'notes' => 'Seeded sample body retrieval.',
                ]);

                $created++;
            }
        });

        $this->command->info("Seeded {$created} body retrieval records across the last {$this->days} days.");
    }

    /**
     * Employees that hold the given role, resolved through the `user_roles` pivot
     * (Employee::roles() points at a non-existent table).
     */
    private function employeesWithRole(string $roleName)
    {
        $role = Role::where('name', $roleName)->first();

        if (! $role) {
            return collect();
        }

        $userIds = DB::table('user_roles')->where('role_id', $role->id)->pluck('user_id');

        return Employee::whereIn('user_id', $userIds)->get();
    }

    /**
     * A moment a few weeks ago, never in the future.
     */
    private function moment(int $daysAgo, int $hour): Carbon
    {
        return $this->clamp(now()->startOfDay()->subDays($daysAgo)->setTime($hour, 0));
    }

    /**
     * Keep derived timestamps (retrieved / certificate) in the past.
     */
    private function clamp(Carbon $moment): Carbon
    {
        return $moment->lessThan(now()) ? $moment : now()->subMinutes(30);
    }
}
