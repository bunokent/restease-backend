<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class VehicleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Seeds a small fleet of interment delivery vehicles. The set intentionally
     * includes vehicles in different statuses (available, in use, maintenance,
     * inactive) so the wake schedule's vehicle-assignment logic has data to
     * exercise.
     *
     * Idempotent: re-running it will not duplicate rows.
     */
    public function run(): void
    {
        if (Vehicle::query()->exists()) {
            $this->command->info('Vehicles already seeded; skipping.');

            return;
        }

        $now = Carbon::now();

        $vehicles = [
            // ==========================================
            // AVAILABLE VEHICLES
            // ==========================================
            [
                'data' => [
                    'name' => 'Funeral Van 01',
                    'type' => 'van',
                    'plate_number' => 'ABC-1234',
                    'model' => 'Toyota HiAce',
                    'color' => 'white',
                    'status' => Vehicle::STATUS_AVAILABLE,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],
            [
                'data' => [
                    'name' => 'Funeral Van 02',
                    'type' => 'van',
                    'plate_number' => 'DEF-5678',
                    'model' => 'Mitsubishi L300',
                    'color' => 'silver',
                    'status' => Vehicle::STATUS_AVAILABLE,
                    'created_at' => $now->copy()->subDays(5),
                    'updated_at' => $now->copy()->subDays(5),
                ],
            ],
            [
                'data' => [
                    'name' => 'Hearse 01',
                    'type' => 'hearse',
                    'plate_number' => 'GHI-9012',
                    'model' => 'Toyota HiAce',
                    'color' => 'black',
                    'status' => Vehicle::STATUS_AVAILABLE,
                    'created_at' => $now->copy()->subDays(15),
                    'updated_at' => $now->copy()->subDays(10),
                ],
            ],
            // ==========================================
            // IN-USE VEHICLE
            // ==========================================
            [
                'data' => [
                    'name' => 'Service Vehicle 01',
                    'type' => 'service vehicle',
                    'plate_number' => 'JKL-3456',
                    'model' => 'Toyota Innova',
                    'color' => 'white',
                    'status' => Vehicle::STATUS_IN_USE,
                    'created_at' => $now->copy()->subDays(20),
                    'updated_at' => $now->copy()->subDay(),
                ],
            ],
            // ==========================================
            // MAINTENANCE VEHICLE
            // ==========================================
            [
                'data' => [
                    'name' => 'Hearse 02',
                    'type' => 'hearse',
                    'plate_number' => 'MNO-7890',
                    'model' => 'Hyundai Starex',
                    'color' => 'black',
                    'status' => Vehicle::STATUS_MAINTENANCE,
                    'created_at' => $now->copy()->subDays(30),
                    'updated_at' => $now->copy()->subDays(2),
                ],
            ],
            // ==========================================
            // INACTIVE VEHICLE
            // ==========================================
            [
                'data' => [
                    'name' => 'Funeral Van 03',
                    'type' => 'van',
                    'plate_number' => 'PQR-4321',
                    'model' => 'Mitsubishi L300',
                    'color' => 'gray',
                    'status' => Vehicle::STATUS_INACTIVE,
                    'created_at' => $now->copy()->subDays(60),
                    'updated_at' => $now->copy()->subDays(14),
                ],
            ],
        ];

        DB::transaction(function () use ($vehicles) {
            foreach ($vehicles as $item) {
                Vehicle::create($item['data']);
            }
        });

        $this->command->info('Vehicles seeded successfully!');
        $this->command->info('Total: '.count($vehicles).' vehicles');
    }
}
