<?php

declare(strict_types=1);

namespace App\Http\Controllers\HRIS;

use App\Enums\PayrollPeriodStatus;
use App\Enums\PayrollRateType;
use App\Enums\PayrollStatus;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\HRIS\GeneratePayrollRequest;
use App\Http\Requests\HRIS\StorePayrollPaymentRequest;
use App\Http\Requests\HRIS\UpdatePayrollBonusesRequest;
use App\Http\Requests\HRIS\UpdatePayrollDeductionsRequest;
use App\Models\BodyRetrievalRecord;
use App\Models\ManufacturedCasket;
use App\Models\PayRate;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\Role;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PayrollController extends ApiController
{
    /**
     * Relations carried by every payroll response.
     *
     * @var array<int, string>
     */
    private const PAYROLL_RELATIONS = ['employee', 'role', 'payments', 'deductions', 'bonuses'];

    /**
     * Payrolls for a role in a given week, plus the roles and periods used by the
     * week selector and role tabs.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $roleOrder = array_flip(RoleName::payrollRoles());

        $roles = Role::whereIn('name', RoleName::payrollRoles())
            ->get()
            ->sortBy(fn (Role $role) => $roleOrder[$role->name] ?? PHP_INT_MAX)
            ->values();

        $periods = PayrollPeriod::orderByDesc('start_date')->get();

        $roleId = (int) $request->query('role_id');
        $weekStart = $request->query('week_start');

        $period = null;
        $payrolls = collect();

        if ($roleId > 0 && is_string($weekStart) && $weekStart !== '') {
            $period = PayrollPeriod::whereDate('start_date', Carbon::parse($weekStart)->toDateString())->first();

            if ($period !== null) {
                $payrolls = Payroll::with(self::PAYROLL_RELATIONS)
                    ->where('payroll_period_id', $period->id)
                    ->where('role_id', $roleId)
                    ->orderByDesc('gross_amount')
                    ->get();
            }
        }

        return $this->ok('Payrolls fetched successfully.', [
            'roles' => $roles,
            'periods' => $periods,
            'period' => $period,
            'payrolls' => $payrolls,
        ]);
    }

    /**
     * A single payroll with its employee, role, weekly period, priced tasks and
     * every payment recorded against it. Powers the Payroll Details page.
     */
    public function show(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll ID');
        }

        $payroll = Payroll::with([
            'employee',
            'role',
            'payrollPeriod',
            'deductions',
            'bonuses',
            'payrollItems' => fn ($query) => $query->with('source')->orderBy('created_at'),
            'payments' => fn ($query) => $query->with('createdBy')->orderBy('paid_at'),
        ])->find($id);

        if ($payroll === null) {
            return $this->notFound('Payroll not found.');
        }

        return $this->ok('Payroll fetched successfully.', $payroll);
    }

    /**
     * Generate the first draft payrolls for a role's week.
     *
     * Use {@see refresh()} afterwards to pull in tasks that finish later on.
     */
    public function generate(GeneratePayrollRequest $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $data = $request->validated();

        $role = Role::find($data['role_id']);

        if (! $role || ! in_array($role->name, RoleName::payrollRoles(), true)) {
            return $this->unprocessableEntity([
                'errors' => ['role_id' => ['The selected role is not eligible for task-based payroll.']],
            ]);
        }

        $weekStart = Carbon::parse($data['week_start'])->startOfDay();

        $existing = PayrollPeriod::whereDate('start_date', $weekStart->toDateString())->first();

        if ($existing !== null && $existing->status === PayrollPeriodStatus::Closed->value) {
            return $this->unprocessableEntity([
                'errors' => ['week_start' => ['This payroll period is already closed.']],
            ]);
        }

        try {
            $result = $this->generateDraftsForRole($role, $weekStart);
        } catch (CustomValidationException $exception) {
            return $this->payRateUnprocessable($exception);
        } catch (Throwable $throwable) {
            Log::error('Failed to generate payroll drafts', [
                'message' => $throwable->getMessage(),
                'role_id' => $data['role_id'],
                'week_start' => $data['week_start'],
            ]);

            return $this->internalServerError('Something went wrong while generating the payroll drafts.');
        }

        return $this->created('Payroll drafts generated successfully.', [
            'period' => $result['period'],
            'payrolls' => $result['payrolls'],
        ]);
    }

    /**
     * Refresh a role's draft payrolls with tasks that finished after the drafts
     * were generated.
     *
     * Only the missing items are appended to the existing drafts; payments are
     * never touched and finalized or paid payrolls stay locked. This is a safe,
     * item-level alternative to regenerating the whole payroll.
     */
    public function refresh(GeneratePayrollRequest $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $data = $request->validated();

        $role = Role::find($data['role_id']);

        if (! $role || ! in_array($role->name, RoleName::payrollRoles(), true)) {
            return $this->unprocessableEntity([
                'errors' => ['role_id' => ['The selected role is not eligible for task-based payroll.']],
            ]);
        }

        $weekStart = Carbon::parse($data['week_start'])->startOfDay();

        $period = PayrollPeriod::whereDate('start_date', $weekStart->toDateString())->first();

        if ($period === null) {
            return $this->unprocessableEntity([
                'message' => 'No payroll has been generated for this week yet.',
                'errors' => ['week_start' => ['No payroll has been generated for this week yet.']],
            ]);
        }

        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return $this->unprocessableEntity([
                'errors' => ['week_start' => ['This payroll period is already closed.']],
            ]);
        }

        try {
            $payrolls = $this->syncDraftPayrolls($role, $period);
        } catch (CustomValidationException $exception) {
            return $this->payRateUnprocessable($exception);
        } catch (Throwable $throwable) {
            Log::error('Failed to refresh payroll drafts', [
                'message' => $throwable->getMessage(),
                'role_id' => $data['role_id'],
                'week_start' => $data['week_start'],
            ]);

            return $this->internalServerError('Something went wrong while refreshing the payroll drafts.');
        }

        return $this->ok('Payroll items refreshed successfully.', [
            'period' => $period,
            'payrolls' => $payrolls,
        ]);
    }

    /**
     * Replace the deduction line items of a draft payroll with the submitted list.
     *
     * Deductions and bonuses behave identically, so both go through
     * {@see updateAdjustments()}.
     */
    public function updateDeductions(UpdatePayrollDeductionsRequest $request, string $id): JsonResponse
    {
        return $this->updateAdjustments(
            $id,
            'deductions',
            $request->validated('deductions'),
            'Payroll deductions updated successfully.',
        );
    }

    /**
     * Replace the bonus line items of a draft payroll with the submitted list.
     */
    public function updateBonuses(UpdatePayrollBonusesRequest $request, string $id): JsonResponse
    {
        return $this->updateAdjustments(
            $id,
            'bonuses',
            $request->validated('bonuses'),
            'Payroll bonuses updated successfully.',
        );
    }

    /**
     * Shared guard + persistence for a payroll's deduction or bonus list.
     *
     * Only draft payrolls can change, row ids must belong to this payroll, and
     * the cached totals and net pay are recomputed from the saved rows.
     *
     * @param  array<int, array{id?: string|null, note: string, amount: float|int|string}>  $rows
     */
    private function updateAdjustments(string $id, string $relation, array $rows, string $message): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll ID');
        }

        $payroll = Payroll::find($id);

        if (! $payroll) {
            return $this->notFound('Payroll not found.');
        }

        if (! $payroll->isDraft()) {
            return $this->unprocessableEntity([
                'message' => 'Only draft payrolls can be edited.',
                'errors' => ['status' => ['Only draft payrolls can be edited.']],
            ]);
        }

        $submittedIds = collect($rows)->pluck('id')->filter()->unique()->values();

        if ($submittedIds->isNotEmpty()) {
            $known = $payroll->{$relation}()->whereIn('id', $submittedIds->all())->pluck('id');

            if ($known->count() !== $submittedIds->count()) {
                return $this->unprocessableEntity([
                    'message' => 'One or more of the selected rows no longer exist.',
                    'errors' => [$relation => ['One or more of the selected rows no longer exist.']],
                ]);
            }
        }

        DB::transaction(function () use ($payroll, $relation, $rows) {
            $this->syncAdjustments($payroll, $relation, $rows);
            $this->recalculateAdjustments($payroll);
        });

        return $this->ok($message, $payroll->fresh()->load(self::PAYROLL_RELATIONS));
    }

    /**
     * Persist one kind of adjustment list.
     *
     * Rows that carry an id are updated in place so their identity survives, new
     * rows are created and anything left out of the list is removed — which is
     * how the dialog both adds several rows and deletes one.
     *
     * @param  array<int, array{id?: string|null, note: string, amount: float|int|string}>  $rows
     */
    private function syncAdjustments(Payroll $payroll, string $relation, array $rows): void
    {
        $kept = [];

        foreach ($rows as $row) {
            $attributes = [
                'note' => trim((string) $row['note']),
                'amount' => round((float) $row['amount'], 2),
            ];

            $existing = isset($row['id']) && $row['id'] !== null
                ? $payroll->{$relation}()->whereKey($row['id'])->first()
                : null;

            if ($existing !== null) {
                $existing->update($attributes);
                $kept[] = $existing->id;

                continue;
            }

            $kept[] = $payroll->{$relation}()->create($attributes)->id;
        }

        $query = $payroll->{$relation}();

        $kept === [] ? $query->delete() : $query->whereNotIn('id', $kept)->delete();
    }

    /**
     * Recompute the deduction and bonus totals and the resulting net pay from the
     * saved adjustment line items, then persist the payroll.
     */
    private function recalculateAdjustments(Payroll $payroll): void
    {
        $payroll->total_deductions = round((float) $payroll->deductions()->sum('amount'), 2);
        $payroll->total_bonuses = round((float) $payroll->bonuses()->sum('amount'), 2);
        $payroll->recalculateNet();
        $payroll->save();
    }

    /**
     * Finalize a draft payroll so it becomes read-only.
     */
    public function finalize(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll ID');
        }

        $payroll = Payroll::find($id);

        if (! $payroll) {
            return $this->notFound('Payroll not found.');
        }

        if (! $payroll->isDraft()) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['Only draft payrolls can be finalized.']],
            ]);
        }

        $payroll->status = PayrollStatus::Finalized->value;
        $payroll->save();

        return $this->ok('Payroll finalized successfully.', $payroll->load(self::PAYROLL_RELATIONS));
    }

    /**
     * Record a cash or cheque payment against a finalized payroll. Once the payroll
     * is fully paid its status becomes "paid"; once every payroll in the period is
     * settled, the weekly period is closed.
     */
    public function storePayment(StorePayrollPaymentRequest $request, string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll ID');
        }

        $payroll = Payroll::with('payments')->find($id);

        if (! $payroll) {
            return $this->notFound('Payroll not found.');
        }

        if (! $payroll->isFinalized()) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['Only finalized payrolls can be paid.']],
            ]);
        }

        $data = $request->validated();

        $amount = round((float) $data['amount'], 2);
        $outstanding = round((float) $payroll->net_amount - (float) $payroll->payments->sum('amount'), 2);

        if ($amount > $outstanding) {
            return $this->unprocessableEntity([
                'errors' => ['amount' => ['The amount exceeds the remaining balance of '.number_format($outstanding, 2).'.']],
            ]);
        }

        $createdBy = Auth::user()?->employee?->id;

        $payment = DB::transaction(function () use ($payroll, $data, $amount, $createdBy) {
            $payment = $payroll->payments()->create([
                'type' => $data['type'],
                'amount' => $amount,
                'paid_at' => $data['paid_at'] ?? now()->toDateString(),
                'invoice_number' => $data['invoice_number'] ?? null,
                'cheque_number' => $data['cheque_number'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'cheque_date' => $data['cheque_date'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $createdBy,
            ]);

            $paid = round((float) $payroll->payments()->sum('amount'), 2);

            if ($paid >= (float) $payroll->net_amount) {
                $payroll->status = PayrollStatus::Paid->value;
                $payroll->save();
            }

            $this->closePeriodIfSettled($payroll->payrollPeriod);

            return $payment;
        });

        return $this->created('Payroll payment recorded successfully.', [
            'payment' => $payment,
            'payroll' => $payroll->fresh()->load(self::PAYROLL_RELATIONS),
        ]);
    }

    /**
     * Close a payroll period once every payroll in it is settled (paid or void).
     */
    private function closePeriodIfSettled(?PayrollPeriod $period): void
    {
        if ($period === null || $period->status === PayrollPeriodStatus::Closed->value) {
            return;
        }

        $pending = Payroll::where('payroll_period_id', $period->id)
            ->whereNotIn('status', [PayrollStatus::Paid->value, PayrollStatus::Void->value])
            ->exists();

        if ($pending) {
            return;
        }

        $period->status = PayrollPeriodStatus::Closed->value;
        $period->closed_at = now();
        $period->save();
    }

    /**
     * Generate the primary draft payrolls for a role for the week beginning
     * $weekStart, creating the weekly period when it does not exist yet.
     *
     * @return array{period: PayrollPeriod, payrolls: Collection<int, Payroll>}
     */
    private function generateDraftsForRole(Role $role, Carbon $weekStart): array
    {
        $weekStart = $weekStart->copy()->startOfDay();

        $period = PayrollPeriod::firstOrCreate(
            [
                'start_date' => $weekStart->toDateString(),
                'end_date' => $weekStart->copy()->addDays(6)->toDateString(),
            ],
            ['status' => PayrollPeriodStatus::Open->value],
        );

        return [
            'period' => $period,
            'payrolls' => $this->syncDraftPayrolls($role, $period),
        ];
    }

    /**
     * Add any missing task items to a role's draft payrolls for a period.
     *
     * Tasks are collected per worker from the period's week: a draft payroll is
     * created for a worker who does not have one yet, missing items are appended
     * and each payroll's totals are recalculated. Tasks that have already been
     * priced (unique source_type + source_id + role_id) are skipped, so the call
     * is idempotent. Finalized or paid payrolls are locked and left untouched,
     * along with their payments.
     *
     * @return Collection<int, Payroll>
     */
    private function syncDraftPayrolls(Role $role, PayrollPeriod $period): Collection
    {
        $weekStart = Carbon::parse($period->start_date)->startOfDay();
        $weekEnd = Carbon::parse($period->end_date)->endOfDay();

        $tasks = $this->tasksForRole($role, $weekStart, $weekEnd);

        return DB::transaction(function () use ($role, $period, $tasks) {
            foreach ($tasks->groupBy(fn (Model $task) => $this->taskEmployeeId($role, $task)) as $employeeId => $employeeTasks) {
                if ($employeeId === null || $employeeId === '') {
                    continue;
                }

                $payroll = Payroll::firstOrCreate(
                    [
                        'payroll_period_id' => $period->id,
                        'employee_id' => $employeeId,
                    ],
                    [
                        'role_id' => $role->id,
                        'status' => PayrollStatus::Draft->value,
                    ],
                );

                // Refreshing only ever touches drafts; finalized or paid payrolls are locked.
                if (! $payroll->isDraft()) {
                    continue;
                }

                foreach ($employeeTasks as $task) {
                    $this->createItemForTask($payroll, $role, $task);
                }

                $this->recalculateTotals($payroll);
            }

            return Payroll::with(self::PAYROLL_RELATIONS)
                ->where('payroll_period_id', $period->id)
                ->where('role_id', $role->id)
                ->orderByDesc('gross_amount')
                ->get();
        });
    }

    /**
     * Finished tasks for the role's week.
     *
     * Each payroll role draws its tasks from a different source. Drivers are paid
     * per body retrieval, while carpenters, painters and designers are paid per
     * manufactured casket — using the completion timestamp for their own stage
     * (carpented / painted / designed) as the date the task was finished.
     *
     * @return Collection<int, Model>
     */
    private function tasksForRole(Role $role, Carbon $weekStart, Carbon $weekEnd): Collection
    {
        $source = $this->taskSource($role);

        if ($source === null) {
            return collect();
        }

        [$model, $employeeColumn, $timestampColumn] = $source;

        return $model::query()
            ->whereNotNull($employeeColumn)
            ->whereNotNull($timestampColumn)
            ->whereBetween($timestampColumn, [$weekStart, $weekEnd])
            ->get();
    }

    /**
     * Task source for a payroll role as [model, employee column, completion column].
     *
     * The completion column holds the timestamp at which the worker finished the
     * task; it decides both which pay rate applies and, for shift work such as
     * body retrieval, whether the task was night work.
     *
     * @return array{0: class-string<Model>, 1: string, 2: string}|null
     */
    private function taskSource(Role $role): ?array
    {
        return match ($role->name) {
            RoleName::Driver->value => [BodyRetrievalRecord::class, 'driver_id', 'arrived_at'],
            RoleName::Carpenter->value => [ManufacturedCasket::class, 'created_by', 'carpented'],
            RoleName::Painter->value => [ManufacturedCasket::class, 'painted_by', 'painted'],
            RoleName::Designer->value => [ManufacturedCasket::class, 'designed_by', 'designed'],
            default => null,
        };
    }

    /**
     * The employee who completed a task.
     */
    private function taskEmployeeId(Role $role, Model $task): ?string
    {
        $source = $this->taskSource($role);

        if ($source === null) {
            return null;
        }

        $value = $task->{$source[1]};

        return $value === null ? null : (string) $value;
    }

    /**
     * The moment a task was completed.
     */
    private function taskTimestamp(Role $role, Model $task): ?CarbonInterface
    {
        $source = $this->taskSource($role);

        return $source === null ? null : $task->{$source[2]};
    }

    /**
     * Persist a payroll item for a task, if it is not already priced.
     */
    private function createItemForTask(Payroll $payroll, Role $role, Model $task): void
    {
        $sourceId = (string) $task->getKey();

        $alreadyPaid = PayrollItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $sourceId)
            ->where('role_id', $role->id)
            ->exists();

        if ($alreadyPaid) {
            return;
        }

        [$rateType, $rate] = $this->resolveRate($role, $task);

        if ($rate === null) {
            $taskDate = $this->taskTimestamp($role, $task)?->toDateString() ?? 'the task date';
            $roleName = RoleName::tryFrom($role->name)?->displayName() ?? $role->name;

            throw new CustomValidationException(
                'pay_rate',
                "No pay rate is set for {$roleName} covering {$taskDate}. Add a pay rate before generating payroll.",
            );
        }

        PayrollItem::create([
            'payroll_id' => $payroll->id,
            'source_type' => $task->getMorphClass(),
            'source_id' => $sourceId,
            'role_id' => $role->id,
            'rate_type' => $rateType,
            'rate' => $rate,
            'amount' => $rate,
        ]);
    }

    /**
     * Resolve the rate type + amount for a task from the pay rate effective on
     * its completion date. Night work (18:00–06:00) uses the night rate when one exists.
     *
     * @return array{0: string|null, 1: float|null}
     */
    private function resolveRate(Role $role, Model $task): array
    {
        $at = $this->taskTimestamp($role, $task);
        $date = $at?->toDateString();

        if ($date === null) {
            return [null, null];
        }

        $payRate = PayRate::query()
            ->where('role_id', $role->id)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $date);
            })
            ->orderByDesc('effective_from')
            ->first();

        if ($payRate === null) {
            return [null, null];
        }

        if ($payRate->night_rate === null) {
            return [PayrollRateType::Flat->value, (float) $payRate->day_rate];
        }

        $hour = (int) $at->format('G');
        $isNight = $hour >= 18 || $hour < 6;

        if ($isNight) {
            return [PayrollRateType::Night->value, (float) $payRate->night_rate];
        }

        return [PayrollRateType::Day->value, (float) $payRate->day_rate];
    }

    /**
     * Recompute task_count, gross_amount and net_amount from the payroll's items.
     *
     * The deduction and bonus line items are summed back in via
     * {@see recalculateAdjustments()}, so refreshing a draft never drops the
     * adjustments that were already applied to it.
     */
    private function recalculateTotals(Payroll $payroll): void
    {
        $items = $payroll->payrollItems()->get();

        $payroll->task_count = $items->count();
        $payroll->gross_amount = round((float) $items->sum('amount'), 2);

        $this->recalculateAdjustments($payroll);
    }

    /**
     * Turn a missing pay rate into a 422 that carries a toastable message.
     */
    private function payRateUnprocessable(CustomValidationException $exception): JsonResponse
    {
        return $this->unprocessableEntity([
            'message' => $exception->getErrorMessage(),
            'errors' => [
                $exception->getField() => [$exception->getErrorMessage()],
            ],
        ]);
    }

    private function canManagePayroll(): bool
    {
        $user = Auth::user();

        return $user !== null
            && ($user->hasRoleName(RoleName::Admin->value) || $user->hasRoleName(RoleName::HRPersonnel->value));
    }
}
