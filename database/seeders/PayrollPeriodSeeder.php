<?php

namespace Database\Seeders;

use App\Http\Controllers\HRIS\PayrollController;
use App\Models\BodyRetrievalRecord;
use App\Models\CashAdvanceRequest;
use App\Models\CashDisbursementRequest;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\DeceasedProfile;
use App\Models\Employee;
use App\Models\ManufacturedCasket;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds two fully settled weekly payroll periods — October 18–24 and
 * October 25–31 — together with the work they pay for:
 *
 *  - body retrievals for the driver, and
 *  - manufactured caskets for the carpenter, painter and designer,
 *
 * plus each period's released cash disbursement and an outstanding cash advance
 * per task-based worker. The advance is capped so it can never exceed a week's
 * net pay.
 *
 * Once both weeks are settled, one more advance is left outstanding for the
 * current week (November 1–7) so the cash-advance module has a live, payable
 * deduction while the November tasks (seeded elsewhere) wait to be priced.
 *
 * The payslips, deductions and disbursement are produced through the real
 * {@see PayrollController} so the seeded data matches the app's own pricing
 * exactly rather than a hand-rolled copy of it.
 */
class PayrollPeriodSeeder extends Seeder
{
    /** The two weekly periods, inclusive. */
    private const PERIODS = [
        ['2026-10-18', '2026-10-24'],
        ['2026-10-25', '2026-10-31'],
    ];

    /** Hard ceiling for a seeded cash advance. */
    private const ADVANCE_CAP = 500.0;

    /**
     * The outstanding advance left for the current week, per task-based role.
     * Every amount sits far below a week's gross pay for its role, so settling
     * it can never pull the net pay down to zero.
     */
    private const ONGOING_ADVANCES = [
        'driver' => 300.0,
        'carpenter' => 500.0,
        'painter' => 400.0,
        'designer' => 450.0,
    ];

    /** The week the outstanding advance is released for (inclusive). */
    private const ONGOING_ADVANCE_START = '2026-11-01';

    private const ONGOING_ADVANCE_END = '2026-11-07';

    /** Marks the body retrievals this seeder creates. */
    private const TASK_NOTE = 'Seeded payroll body retrieval.';

    public function run(): void
    {
        $hr = User::where('email', 'hr@gmail.com')->first();

        if ($hr === null) {
            $this->command->error('HR demo user missing. Please run EmployeeSeeder first.');

            return;
        }

        $employees = $this->demoEmployees();

        if (count($employees) < 4) {
            $this->command->error('Demo payroll employees missing. Please run EmployeeSeeder first.');

            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($hr);

        try {
            foreach (self::PERIODS as [$start, $end]) {
                $this->seedPeriod(
                    Carbon::parse($start)->startOfDay(),
                    Carbon::parse($end)->startOfDay(),
                    $employees,
                    $hr,
                );
            }

            // Leave one advance outstanding for the current week. Both settled
            // weeks above pay theirs off, so this is what keeps the "ongoing"
            // cash advance tab populated.
            $this->seedOngoingAdvances($employees, $hr);
        } finally {
            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            }
        }
    }

    /**
     * @param  array<string, Employee>  $employees
     */
    private function seedPeriod(Carbon $start, Carbon $end, array $employees, User $hr): void
    {
        $period = PayrollPeriod::firstOrCreate(
            [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ],
            ['status' => 'open'],
        );

        if (Payslip::where('payroll_period_id', $period->id)->exists()) {
            $this->command->info("Payroll {$period->start_date} – {$period->end_date} already seeded; skipping.");

            return;
        }

        DB::transaction(function () use ($period, $start, $end, $employees, $hr) {
            $controller = app(PayrollController::class);

            // 1. The work the period pays for.
            $this->seedTasks($start, $end, $employees);

            // 2. Make sure every worker has one outstanding advance *before* the
            //    payslips are priced, so this period's sync picks it up as a
            //    deduction exactly once. A worker still carrying an advance from
            //    an earlier period keeps that one instead.
            $this->seedAdvances($period, $employees, $hr);

            // 3. Draft payslips, priced from the tasks and the advance deduction.
            $controller->sync($period->id);

            // 4. Finalize every payslip → the period's disbursement is raised.
            $controller->finalizeAll($period->id);

            // 5. Release the funds.
            $this->releaseDisbursement($period, $hr, $end);

            // 6. Mark every payslip received — the cash is drawn down and the
            //    period closes itself.
            foreach (Payslip::where('payroll_period_id', $period->id)->pluck('id') as $payslipId) {
                $controller->markReceived(
                    new Request(['received_at' => $end->toDateString()]),
                    (string) $payslipId,
                );
            }
        });

        $this->command->info("Seeded settled payroll {$period->start_date} – {$period->end_date}.");
    }

    /**
     * @param  array<string, Employee>  $employees
     */
    private function seedTasks(Carbon $start, Carbon $end, array $employees): void
    {
        $driver = $employees['driver'];
        $carpenter = $employees['carpenter'];
        $painter = $employees['painter'];
        $designer = $employees['designer'];

        $places = [
            "St. Luke's Medical Center",
            'City General Hospital',
            'Provincial Morgue',
            'Home residence',
        ];

        // Body retrievals — six across the week. One deliberately spans the
        // day→night boundary (16:30 → 20:30) so the split driver rate has a
        // concrete example; the rest alternate day and night.
        foreach ([0, 1, 2, 3, 5, 6] as $offset) {
            if ($offset === 2) {
                $retrievedAt = $start->copy()->addDays($offset)->setTime(16, 30);
                $arrivedAt = $start->copy()->addDays($offset)->setTime(20, 30);
            } else {
                $night = $offset % 3 === 0;
                $arrivedAt = $start->copy()->addDays($offset)->setTime(
                    $night ? rand(19, 23) : rand(8, 16),
                    rand(0, 59),
                );
                $retrievedAt = $arrivedAt->copy()->subMinutes(rand(90, 240));
            }
            $place = $places[$offset % count($places)];

            $profile = DeceasedProfile::create([
                'f_name' => fake()->firstName(),
                'l_name' => fake()->lastName(),
                'sex' => fake()->randomElement(['male', 'female']),
                'dob' => fake()->dateTimeBetween('-90 years', '-18 years')->format('Y-m-d'),
                'place_of_death' => $place,
                'informant_name' => fake()->name(),
                'phone_number' => '+639'.fake()->numerify('#########'),
            ]);

            BodyRetrievalRecord::create([
                'deceased_profile_id' => $profile->id,
                'hospital_or_morgue' => $place,
                'driver_id' => $driver->id,
                'retrieved_at' => $retrievedAt,
                'arrived_at' => $arrivedAt,
                'death_certificate_received' => true,
                'death_certificate_received_at' => $arrivedAt->copy(),
                'created_by' => $driver->id,
                'notes' => self::TASK_NOTE,
            ]);
        }

        $caskets = Casket::where('is_purchasable', false)->get();

        if ($caskets->isEmpty()) {
            return;
        }

        // Manufactured caskets — carpented, painted and designed inside the week.
        foreach ([1, 2, 4, 5] as $offset) {
            $casket = $caskets->random();
            $day = $start->copy()->addDays($offset);
            $carpentedAt = $day->copy()->setTime(9, 0);
            $paintedAt = $day->copy()->setTime(13, 0);
            $designedAt = $day->copy()->setTime(16, 0);
            $price = (float) $casket->price;

            $request = CasketRequest::create([
                'casket_id' => $casket->id,
                'deadline' => $end->copy()->addDays(7)->toDateString(),
            ]);

            ManufacturedCasket::create([
                'casket_request_id' => $request->id,
                'serial_num' => 'MC-'.$start->format('ymd').'-'.strtoupper(Str::random(5)),
                'status' => ManufacturedCasket::STATUS_DONE,
                'created_by' => $carpenter->id,
                'painted_by' => $painter->id,
                'designed_by' => $designer->id,
                'carpenter_accepted_at' => $carpentedAt->copy()->subHours(2),
                'carpented' => $carpentedAt,
                'painter_accepted_at' => $paintedAt->copy()->subHours(2),
                'painted' => $paintedAt,
                'designer_accepted_at' => $designedAt->copy()->subHours(2),
                'designed' => $designedAt,
                'carpenter_rate' => round(max(100.0, $price * 0.020), 2),
                'painter_rate' => round(max(100.0, $price * 0.015), 2),
                'designer_rate' => round(max(100.0, $price * 0.018), 2),
            ]);
        }
    }

    /**
     * Give every worker without an outstanding advance one for the period. The
     * amount never exceeds ₱500 — far below a week's gross for every task-based
     * role — so the deduction can never exceed the net pay.
     *
     * @param  array<string, Employee>  $employees
     */
    private function seedAdvances(PayrollPeriod $period, array $employees, User $hr): void
    {
        foreach ($employees as $employee) {
            $hasOngoing = CashAdvanceRequest::where('employee_id', $employee->id)
                ->where('payment_status', 'ongoing')
                ->exists();

            if ($hasOngoing) {
                continue;
            }

            $amount = self::ADVANCE_CAP;
            $at = Carbon::parse($period->start_date);

            CashAdvanceRequest::create([
                'advance_number' => $this->nextAdvanceNumber(),
                'employee_id' => $employee->id,
                'advance_amount' => $amount,
                'required_date' => $period->start_date,
                'status' => 'completed',
                // Outstanding, so payroll draws it down on this period's sync.
                'payment_status' => 'ongoing',
                'reviewed_by' => $hr->employee?->id,
                'reviewed_at' => $at,
                'actual_released_amount' => $amount,
                'released_at' => $period->start_date,
                'form_generated_at' => $at,
                'form_generated_by' => $hr->employee?->id,
                'completed_at' => $at,
                'completed_by' => $hr->employee?->id,
                'remarks' => 'Seeded cash advance for the '.$period->start_date.' payroll period.',
            ]);
        }
    }

    /**
     * Leave one advance outstanding per task-based worker for the current week
     * (November 1–7). Each is released, marked ongoing and never deducted here,
     * so it shows as a live, payable advance the next payroll run settles. The
     * amount is far below the role's weekly gross, so the deduction leaves the
     * net pay above zero.
     *
     * @param  array<string, Employee>  $employees
     */
    private function seedOngoingAdvances(array $employees, User $hr): void
    {
        $releasedAt = Carbon::parse(self::ONGOING_ADVANCE_START);
        $payableBy = Carbon::parse(self::ONGOING_ADVANCE_END);

        foreach (self::ONGOING_ADVANCES as $role => $amount) {
            $employee = $employees[$role] ?? null;

            if ($employee === null) {
                continue;
            }

            // A worker still carrying an earlier advance keeps that one.
            $hasOngoing = CashAdvanceRequest::where('employee_id', $employee->id)
                ->where('payment_status', 'ongoing')
                ->exists();

            if ($hasOngoing) {
                continue;
            }

            CashAdvanceRequest::create([
                'advance_number' => $this->nextAdvanceNumber(),
                'employee_id' => $employee->id,
                'advance_amount' => $amount,
                'required_date' => $payableBy->toDateString(),
                'status' => 'completed',
                // Outstanding, so the next payroll run draws it down.
                'payment_status' => 'ongoing',
                'reviewed_by' => $hr->employee?->id,
                'reviewed_at' => $releasedAt,
                'actual_released_amount' => $amount,
                'released_at' => $releasedAt->toDateString(),
                'form_generated_at' => $releasedAt,
                'form_generated_by' => $hr->employee?->id,
                'completed_at' => $releasedAt,
                'completed_by' => $hr->employee?->id,
                'remarks' => 'Seeded ongoing cash advance payable on the Nov 1 – 7, 2026 payroll week.',
            ]);
        }
    }

    /**
     * Release the disbursement the finalize step raised, funding it with the
     * period's exact net total so the payslips can be drawn down against it.
     */
    private function releaseDisbursement(PayrollPeriod $period, User $hr, Carbon $end): void
    {
        $disbursement = CashDisbursementRequest::where('payroll_period_id', $period->id)
            ->whereNotIn('status', ['disbursed', 'completed'])
            ->latest()
            ->first();

        if ($disbursement === null) {
            return;
        }

        $total = round((float) Payslip::where('payroll_period_id', $period->id)->sum('net_amount'), 2);
        $at = Carbon::parse($period->start_date);

        $disbursement->update([
            'status' => 'completed',
            'reviewed_by' => $hr->employee?->id,
            'reviewed_at' => $at,
            'actual_disbursed_amount' => $total,
            'disbursed_at' => $end->toDateString(),
            'form_generated_at' => $at,
            'form_generated_by' => $hr->employee?->id,
            'completed_at' => $at,
            'completed_by' => $hr->employee?->id,
            'balance' => $total,
        ]);
    }

    /**
     * The demo employee for each task-based payroll role.
     *
     * @return array<string, Employee>
     */
    private function demoEmployees(): array
    {
        $employees = [];

        foreach (['driver', 'carpenter', 'painter', 'designer'] as $role) {
            $employee = User::where('email', "{$role}@gmail.com")->first()?->employee;

            if ($employee !== null) {
                $employees[$role] = $employee;
            }
        }

        return $employees;
    }

    private function nextAdvanceNumber(): string
    {
        $sequence = CashAdvanceRequest::count() + 1;

        do {
            $number = 'CAR-'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
            $sequence++;
        } while (CashAdvanceRequest::where('advance_number', $number)->exists());

        return $number;
    }
}
