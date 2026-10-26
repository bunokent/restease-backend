<?php

namespace Database\Seeders;

use App\Models\Chapel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ChapelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Seeds a small set of chapels the funeral home uses for wakes.
     *
     * - Codes are unique and easy to read (SWC, GVC, …).
     * - Prices are realistic for a Philippine funeral home.
     * - The set intentionally includes one "maintenance" and one "unavailable"
     *   chapel so the wake schedule's blocking logic has data to exercise.
     * - Idempotent: re-running it will not duplicate rows.
     */
    public function run(): void
    {
        if (Chapel::query()->exists()) {
            $this->command->info('Chapels already seeded; skipping.');

            return;
        }

        $now = Carbon::now();

        $chapels = [

            // ==========================================
            // AVAILABLE CHAPELS
            // ==========================================
            [
                'data' => [
                    'name' => "St. William's Chapel",
                    'code' => 'SWC',
                    'address' => '123 Rizal St., Barangay San Isidro, Quezon City',
                    'price' => 15000.00,
                    'status' => 'available',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ],

            [
                'data' => [
                    'name' => 'Garden View Chapel',
                    'code' => 'GVC',
                    'address' => '456 Aurora Blvd., Barangay Addition Hills, San Juan',
                    'price' => 22000.00,
                    'status' => 'available',
                    'created_at' => $now->copy()->subDays(10),
                    'updated_at' => $now->copy()->subDays(10),
                ],
            ],

            [
                'data' => [
                    'name' => 'Eternal Light Chapel',
                    'code' => 'ELC',
                    'address' => '789 EDSA, Barangay Highway Hills, Mandaluyong',
                    'price' => 18000.00,
                    'status' => 'available',
                    'created_at' => $now->copy()->subDays(20),
                    'updated_at' => $now->copy()->subDays(20),
                ],
            ],

            // ==========================================
            // MAINTENANCE CHAPEL
            // ==========================================
            [
                'data' => [
                    'name' => 'Peace Memorial Chapel',
                    'code' => 'PMC',
                    'address' => '321 Shaw Blvd., Barangay Kapitolyo, Pasig',
                    'price' => 25000.00,
                    'status' => 'maintenance',
                    'created_at' => $now->copy()->subDays(5),
                    'updated_at' => $now->copy()->subDay(),
                ],
            ],

            // ==========================================
            // UNAVAILABLE CHAPEL
            // ==========================================
            [
                'data' => [
                    'name' => 'Serenity Chapel',
                    'code' => 'SRC',
                    'address' => '654 Ortigas Ave., Barangay Ugong, Pasig',
                    'price' => 20000.00,
                    'status' => 'unavailable',
                    'created_at' => $now->copy()->subDays(30),
                    'updated_at' => $now->copy()->subDays(7),
                ],
            ],
        ];

        DB::transaction(function () use ($chapels) {
            foreach ($chapels as $item) {
                Chapel::create($item['data']);
            }
        });

        $this->command->info('Chapels seeded successfully!');
        $this->command->info('Total: '.count($chapels).' chapels');
    }
}
