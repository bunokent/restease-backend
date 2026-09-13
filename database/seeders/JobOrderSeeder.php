<?php

namespace Database\Seeders;

use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\ManufacturedCasket;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class JobOrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        // Get all caskets
        $caskets = Casket::all();

        if ($caskets->isEmpty()) {
            $this->command->error('No caskets found. Please run CasketSeeder first.');

            return;
        }

        // Get all employees
        $employees = Employee::all();

        if ($employees->isEmpty()) {
            $this->command->error('No employees found. Please run EmployeeSeeder first.');

            return;
        }

        // Find carpenters via user_roles table (does not use Employee::roles())
        $carpenters = $this->findCarpenters();

        if ($carpenters->isEmpty()) {
            $this->command->warn('No carpenters found via user_roles. Using all employees as fallback.');

            $carpenters = $employees;
        }

        // Define the plan: how many jobs per status per carpenter
        $jobPlan = [
            'pending'             => 5,   // shared, assigned to nobody
            'carpenter_accepted'  => 2,   // per carpenter
            'carpented'           => 3,   // per carpenter
        ];

        DB::transaction(function () use ($caskets, $carpenters, $jobPlan) {
            $casketIds = $caskets->pluck('id')->toArray();

            // ─────────────────────────────────────────
            // 1. SHARED PENDING JOBS (visible to all carpenters)
            // ─────────────────────────────────────────
            for ($i = 0; $i < $jobPlan['pending']; $i++) {
                $this->createJobOrder(
                    casketId: $casketIds[array_rand($casketIds)],
                    status: 'pending',
                    assignedTo: null,
                    isCustom: $i % 2 === 0
                );
            }

            // ─────────────────────────────────────────
            // 2. PER-CARPENTER JOBS
            // ─────────────────────────────────────────
            foreach ($carpenters as $carpenter) {
                // In-progress jobs for this carpenter
                for ($i = 0; $i < $jobPlan['carpenter_accepted']; $i++) {
                    $this->createJobOrder(
                        casketId: $casketIds[array_rand($casketIds)],
                        status: 'carpenter_accepted',
                        assignedTo: $carpenter->id,
                        isCustom: false
                    );
                }

                // Completed jobs for this carpenter
                for ($i = 0; $i < $jobPlan['carpented']; $i++) {
                    $this->createJobOrder(
                        casketId: $casketIds[array_rand($casketIds)],
                        status: 'carpented',
                        assignedTo: $carpenter->id,
                        isCustom: false
                    );
                }
            }
        });

        // Summary
        $totalPending = $jobPlan['pending'];
        $totalInProgress = $carpenters->count() * $jobPlan['carpenter_accepted'];
        $totalCompleted = $carpenters->count() * $jobPlan['carpented'];

        $this->command->info('✅ Job orders seeded:');
        $this->command->info('   🟡 Shared Pending:      ' . $totalPending . ' (visible to ALL carpenters)');
        $this->command->info('   👥 Carpenters found:    ' . $carpenters->count());
        $this->command->info('   🔵 In Progress:         ' . $totalInProgress);
        $this->command->info('   🟢 Completed:           ' . $totalCompleted);
    }

    /**
     * Find all employees that have the 'carpenter' role.
     * Uses the `user_roles` pivot table directly (avoids Employee::roles()).
     */
    private function findCarpenters()
    {
        $carpenterRole = Role::where('name', 'carpenter')->first();

        if (! $carpenterRole) {
            return collect();
        }

        $userIds = DB::table('user_roles')
            ->where('role_id', $carpenterRole->id)
            ->pluck('user_id')
            ->toArray();

        if (empty($userIds)) {
            return collect();
        }

        return Employee::whereIn('user_id', $userIds)->get();
    }

    /**
     * Create a single job order (CasketRequest + ManufacturedCasket).
     */
    private function createJobOrder(
        int $casketId,
        string $status,
        ?string $assignedTo = null,
        bool $isCustom = false
    ): void {
        // Create the casket request (the order details)
        $casketRequest = CasketRequest::create([
            'casket_id'    => $casketId,
            'deadline'     => $this->getDeadlineFor($status),
            'custom_size'  => $isCustom ? 'Extra Large' : null,
            'custom_color' => $isCustom ? 'Walnut' : null,
            'custom_price' => $isCustom ? 2500.00 : null,
            'created_at'   => now()->subDays(rand(1, 30)),
            'updated_at'   => now(),
        ]);

        // Generate unique serial number
        $serialNumber = 'SN-' . strtoupper(Str::random(8));

        // Build timestamps based on status
        $acceptedAt  = null;
        $carpentedAt = null;

        if (in_array($status, ['carpenter_accepted', 'carpented'])) {
            $acceptedAt = now()->subHours(rand(1, 48));
        }

        if ($status === 'carpented') {
            $carpentedAt = now()->subDays(rand(1, 10));
        }

        // Create the manufactured casket (the production record)
        ManufacturedCasket::create([
            'casket_request_id'     => $casketRequest->id,
            'serial_num'            => $serialNumber,
            'status'                => $status,
            'created_by'            => $assignedTo,
            'carpenter_accepted_at' => $acceptedAt,
            'carpented'             => $carpentedAt,
            'created_at'            => now()->subDays(rand(1, 30)),
            'updated_at'            => now(),
        ]);
    }

    /**
     * Get a realistic deadline based on the status.
     */
    private function getDeadlineFor(string $status): string
    {
        return match ($status) {
            'pending'            => now()->addDays(rand(3, 30))->format('Y-m-d'),
            'carpenter_accepted' => now()->addDays(rand(5, 15))->format('Y-m-d'),
            'carpented'          => now()->addDays(30)->format('Y-m-d'),
            default              => now()->addDays(30)->format('Y-m-d'),
        };
    }
}