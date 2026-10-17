<?php
// database/seeders/ManufacturingSeeder.php

namespace Database\Seeders;

use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManufacturingSeeder extends Seeder
{
    public function run(): void
    {
        // ==========================================================
        // 1. LOOK UP THE EXISTING DEMO USERS
        // ==========================================================
        $carpenter = User::where('email', 'carpenter@gmail.com')->first();
        $painter   = User::where('email', 'painter@gmail.com')->first();
        $designer  = User::where('email', 'designer@gmail.com')->first();

        if (! $carpenter || ! $painter || ! $designer) {
            $this->command->error('Missing demo users. Please run EmployeeSeeder first.');
            return;
        }

        if (! $carpenter->employee || ! $painter->employee || ! $designer->employee) {
            $this->command->error('Demo users have no Employee records. Please fix EmployeeSeeder.');
            return;
        }

        $carpenterEmpId = $carpenter->employee->id;
        $painterEmpId   = $painter->employee->id;
        $designerEmpId  = $designer->employee->id;

        $this->command->info("Using employees: carpenter#{$carpenterEmpId}, painter#{$painterEmpId}, designer#{$designerEmpId}");

        DB::transaction(function () use ($carpenterEmpId, $painterEmpId, $designerEmpId, $carpenter, $painter, $designer) {

            // ==========================================================
            // 2. CASKET CATALOG
            // ==========================================================
            $caskets = [
                ['type' => 'Mahogany', 'size' => 'Standard', 'color' => 'Mahogany Brown', 'price' => 45000.00],
                ['type' => 'Oak',      'size' => 'Standard', 'color' => 'Natural Oak',    'price' => 38000.00],
                ['type' => 'Steel',    'size' => 'Standard', 'color' => 'Silver',         'price' => 52000.00],
                ['type' => 'Cherry',   'size' => 'Large',    'color' => 'Cherry Red',     'price' => 68000.00],
            ];

            $casketModels = collect();
            foreach ($caskets as $data) {
                $casketModels->push(
                    Casket::firstOrCreate(['type' => $data['type']], $data)
                );
            }

            // ==========================================================
            // 3. CREATE JOB ORDERS ACROSS EVERY STAGE
            // ==========================================================

            // ---- PENDING ----
            $this->createJobOrder(
                $casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_PENDING, null, null, null, null
            );
            $this->createJobOrder(
                $casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_PENDING, null, null, null, null
            );

            // ---- CARPENTER ACCEPTED ----
            $this->createJobOrder(
                $casketModels[2], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
                null, now()->subHours(3), null, null
            );

            // ---- CARPENTED ----
            $carpented1 = $this->createJobOrder(
                $casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_CARPENTED,
                now()->subHours(2), now()->subHours(4), null, null
            );
            $carpented2 = $this->createJobOrder(
                $casketModels[3], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_CARPENTED,
                now()->subHours(6), now()->subHours(8), null, null
            );

            // ---- PAINTER ACCEPTED ----
            $this->createJobOrder(
                $casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
                now()->subDay(), now()->subDay(), now()->subHours(3), null
            );

            // ---- PAINTED ----
            $painted1 = $this->createJobOrder(
                $casketModels[2], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_PAINTED,
                now()->subDay(), now()->subDay(), now()->subHours(4), null
            );
            $painted2 = $this->createJobOrder(
                $casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_PAINTED,
                now()->subDays(2), now()->subDays(2), now()->subHours(12), null
            );

            // ---- DONE ----
            $this->createJobOrder(
                $casketModels[3], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_DONE,
                now()->subDays(5), now()->subDays(5),
                now()->subDays(4), now()->subDays(3)
            );
            $this->createJobOrder(
                $casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId,
                ManufacturedCasket::STATUS_DONE,
                now()->subDays(8), now()->subDays(8),
                now()->subDays(7), now()->subDays(6)
            );

            // ==========================================================
            // 4. NOTIFICATIONS
            // ==========================================================

            // --- PAINTER notifications ---
            foreach ([$carpented1, $carpented2] as $job) {
                Notification::create([
                    'user_id'    => $painter->id,
                    'type'       => 'job_assigned',
                    'title'      => 'Casket ready for painting',
                    'message'    => "{$job->serial_num} ({$job->casket_name}) has been carpented and is ready for paint.",
                    'link'       => '/painter/job-orders',
                    'is_read'    => false,
                    'created_at' => $job->carpented_at,
                    'updated_at' => $job->carpented_at,
                ]);
            }

            // --- DESIGNER notifications ---
            foreach ([$painted1, $painted2] as $job) {
                Notification::create([
                    'user_id'    => $designer->id,
                    'type'       => 'job_assigned',
                    'title'      => 'Casket ready for design',
                    'message'    => "{$job->serial_num} ({$job->casket_name}) has been painted and is ready for design.",
                    'link'       => '/designer/job-orders',
                    'is_read'    => false,
                    'created_at' => $job->painted_at,
                    'updated_at' => $job->painted_at,
                ]);
            }

            // --- Welcome notification ---
            foreach ([$carpenter, $painter, $designer] as $user) {
                Notification::create([
                    'user_id'    => $user->id,
                    'type'       => 'general',
                    'title'      => 'Welcome to RestEase',
                    'message'    => "Hi, browse your dashboard to see today's jobs.",
                    'link'       => null,
                    'is_read'    => true,
                    'created_at' => now()->subDays(1),
                    'updated_at' => now()->subDays(1),
                ]);
            }

            // ==========================================================
            // 5. SUMMARY
            // ==========================================================
            $this->command->info('✅ ManufacturingSeeder complete!');
            $this->command->info('   Caskets:       ' . $casketModels->count());
            $this->command->info('   Job orders:    ' . CasketRequest::count());
            $this->command->info('   Notifications: ' . Notification::count());
            $this->command->newLine();
            $this->command->info('🔑 Demo login (password: 123):');
            $this->command->info('   Carpenter → carpenter@gmail.com');
            $this->command->info('   Painter   → painter@gmail.com');
            $this->command->info('   Designer  → designer@gmail.com');
        });
    }

    // ==========================================================
    // HELPER: Create a full job order with a manufactured casket
    // ==========================================================
    private function createJobOrder(
        Casket $casket,
        string $carpenterEmployeeId,
        string $painterEmployeeId,
        string $designerEmployeeId,
        string $status,
        ?Carbon $carpentedAt,
        ?Carbon $carpenterAcceptedAt,
        ?Carbon $paintedAt,
        ?Carbon $designedAt
    ): object {
        $serialNumber = 'SN-' . strtoupper(Str::random(8));

        $casketRequest = CasketRequest::create([
            'casket_id'    => $casket->id,
            'deadline'     => now()->addDays(7),
            'custom_size'  => null,
            'custom_color' => null,
            'custom_price' => null,
        ]);

        ManufacturedCasket::create([
            'casket_request_id'     => $casketRequest->id,
            'serial_num'            => $serialNumber,
            'status'                => $status,
            'created_by'            => $carpenterEmployeeId,
            'painted_by'            => $painterEmployeeId,
            'designed_by'           => $designerEmployeeId,
            'carpented'             => $carpentedAt,
            'carpenter_accepted_at' => $carpenterAcceptedAt,
            'painted'               => $paintedAt,
            'designed'              => $designedAt,
        ]);

        $displayName = trim("{$casket->color} {$casket->type} Casket");

        return (object) [
            'serial_num'   => $serialNumber,
            'casket_name'  => $displayName,
            'carpented_at' => $carpentedAt ?? now(),
            'painted_at'   => $paintedAt ?? now(),
        ];
    }
}