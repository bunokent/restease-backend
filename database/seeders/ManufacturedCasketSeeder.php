<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\ManufacturedCasket;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seeds finished production records for the carpenters, painters and designers
 * so every task-based payroll role has work to be paid for.
 *
 * Every seeded casket is carpented; a subset is also painted and/or designed, so
 * the three roles end up with different task counts. The tasks are dated across
 * a fixed window — November 1 to November 15, 2026 — so the manufacturing roles
 * have work available for that period.
 */
class ManufacturedCasketSeeder extends Seeder
{
    /** The fixed window the finished tasks are spread across (inclusive). */
    private string $startDate = '2026-11-01';

    private string $endDate = '2026-11-15';

    /**
     * @throws Throwable
     */
    public function run(): void
    {
        $caskets = Casket::all();

        if ($caskets->isEmpty()) {
            $this->command->error('No caskets found. Please run CasketSeeder first.');

            return;
        }

        $carpenters = $this->employeesWithRole(RoleName::Carpenter->value);

        if ($carpenters->isEmpty()) {
            $this->command->error('No carpenters found. Please run EmployeeSeeder first.');

            return;
        }

        $painters = $this->employeesWithRole(RoleName::Painter->value);
        $designers = $this->employeesWithRole(RoleName::Designer->value);

        if (ManufacturedCasket::where('serial_num', 'like', 'MC-%')->exists()) {
            $this->command->info('Manufactured casket sample data is already present; skipping.');

            return;
        }

        $start = Carbon::parse($this->startDate)->startOfDay();
        $end = Carbon::parse($this->endDate)->startOfDay();
        $totalDays = (int) $start->diffInDays($end);

        $created = 0;

        DB::transaction(function () use ($caskets, $carpenters, $painters, $designers, $start, $totalDays, &$created) {
            for ($day = 0; $day <= $totalDays; $day++) {
                $carpenter = $carpenters->random();
                $painter = $painters->isNotEmpty() ? $painters->random() : null;
                $designer = $designers->isNotEmpty() ? $designers->random() : null;

                // Carpenter work always happened; painting and designing only on
                // some caskets so each role's task count differs.
                $isPainted = $painter !== null && $day % 3 !== 0;
                $isDesigned = $designer !== null && $day % 2 === 0;

                $dayMoment = $start->copy()->addDays($day);
                $carpentedAt = $dayMoment->copy()->setTime(9, 0);
                $paintedAt = $isPainted ? $dayMoment->copy()->setTime(13, 0) : null;
                $designedAt = $isDesigned ? $dayMoment->copy()->setTime(16, 0) : null;

                $status = match (true) {
                    $isDesigned => ManufacturedCasket::STATUS_DONE,
                    $isPainted => ManufacturedCasket::STATUS_PAINTED,
                    default => ManufacturedCasket::STATUS_CARPENTED,
                };

                $casket = $caskets->random();

                $casketRequest = CasketRequest::create([
                    'casket_id' => $casket->id,
                    'deadline' => $start->copy()->addDays(30)->toDateString(),
                ]);

                ManufacturedCasket::create([
                    'created_by' => $carpenter->id,
                    'painted_by' => $isPainted ? $painter->id : null,
                    'designed_by' => $isDesigned ? $designer->id : null,
                    'casket_request_id' => $casketRequest->id,
                    'serial_num' => 'MC-'.$dayMoment->format('ymd').'-'.Str::upper(Str::random(5)),
                    'status' => $status,
                    'carpented' => $carpentedAt,
                    'painted' => $paintedAt,
                    'designed' => $designedAt,
                    'carpenter_accepted_at' => $carpentedAt->copy()->subHours(2),
                    'painter_accepted_at' => $paintedAt?->copy()->subHours(2),
                    'designer_accepted_at' => $designedAt?->copy()->subHours(2),
                    ...$this->ratesFor($casket),
                ]);

                $created++;
            }
        });

        $this->command->info("Seeded {$created} manufactured caskets from {$this->startDate} to {$this->endDate}.");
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
     * Per-worker manufacturing rates for a casket, matching PayRateSeeder.
     *
     * @return array{carpenter_rate: float, painter_rate: float, designer_rate: float}
     */
    private function ratesFor(Casket $casket): array
    {
        $price = (float) $casket->price;

        return [
            'carpenter_rate' => round(max(100.0, $price * 0.020), 2),
            'painter_rate' => round(max(100.0, $price * 0.015), 2),
            'designer_rate' => round(max(100.0, $price * 0.018), 2),
        ];
    }
}
