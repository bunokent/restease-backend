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
use App\Http\Requests\HRIS\UpdatePayrollDeductionsRequest;
use App\Models\BodyRetrievalRecord;
use App\Models\CashAdvanceRequest;
use App\Models\CashDisbursementRequest;
use App\Models\CashRequestUpdate;
use App\Models\Employee;
use App\Models\IntermentAssignment;
use App\Models\ManufacturedCasket;
use App\Models\PayRate;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\PayslipItem;
use App\Models\Role;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PayrollController extends ApiController
{
    /**
     * Relations carried by every payslip response. The role now lives on the
     * period, so it is eager loaded through payrollPeriod.
     *
     * @var array<int, string>
     */
    private const PAYSLIP_RELATIONS = ['employee', 'payrollPeriod', 'role', 'deductions'];

    /**
     * Payslips for the period covering a role's selected date range, plus the
     * roles and periods used by the range picker and role tabs.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $roles = $this->payrollRoles();

        $roleId = (int) $request->query('role_id');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $periods = PayrollPeriod::orderByDesc('start_date')->get();

        $period = null;
        $payslips = collect();

        $isDate = fn (mixed $value): bool => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;

        if ($isDate($startDate)) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = $isDate($endDate) ? Carbon::parse($endDate)->startOfDay() : $start->copy()->addDays(6);

            $period = PayrollPeriod::whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->orderByDesc('start_date')
                ->first();

            if ($period !== null) {
                $payslipQuery = Payslip::with(self::PAYSLIP_RELATIONS)
                    ->where('payroll_period_id', $period->id);

                if ($roleId > 0) {
                    $payslipQuery->where('role_id', $roleId);
                }

                $payslips = $payslipQuery->orderByDesc('gross_amount')->get();
            }
        }

        return $this->ok('Payslips fetched successfully.', [
            'roles' => $roles,
            'periods' => $periods,
            'period' => $period,
            'payslips' => $payslips,
        ]);
    }

    /**
     * Paginated history of every payslip, filterable by month / year (based on
     * the payroll period) and role, and searchable by payslip number or the
     * employee's name.
     */
    public function history(Request $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $search = trim((string) $request->query('search', ''));
        $role = trim((string) $request->query('role', ''));
        $month = (int) $request->query('month', 0);
        $year = (int) $request->query('year', 0);
        $perPage = (int) $request->query('per_page', 8);

        $query = Payslip::with(['employee', 'payrollPeriod', 'role'])
            ->where('status', '!=', 'draft')
            ->orderByDesc('created_at');

        if ($search !== '') {
            // Case-insensitive name / number search (LOWER works on both
            // PostgreSQL and the SQLite test connection).
            $like = '%'.strtolower($search).'%';

            $query->where(function ($sub) use ($like) {
                $sub->whereRaw('LOWER(payslip_number) LIKE ?', [$like])
                    ->orWhereHas('employee', function ($employeeQuery) use ($like) {
                        $employeeQuery->whereRaw('LOWER(f_name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(l_name) LIKE ?', [$like]);
                    });
            });
        }

        if ($role !== '' && in_array($role, RoleName::payrollRoles(), true)) {
            $query->whereHas('role', fn ($roleQuery) => $roleQuery->where('name', $role));
        }

        if ($month >= 1 && $month <= 12) {
            $query->whereHas('payrollPeriod', fn ($periodQuery) => $periodQuery->whereMonth('start_date', $month));
        }

        if ($year >= 2000) {
            $query->whereHas('payrollPeriod', fn ($periodQuery) => $periodQuery->whereYear('start_date', $year));
        }

        $payslips = $query->paginate(max(1, min($perPage, 100)))->withQueryString();

        return $this->ok('Payslip history fetched successfully.', [
            ...$payslips->toArray(),
        ]);
    }

    /**
     * Paginated list of payroll periods for the periods index.
     */
    public function periods(Request $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $status = trim((string) $request->query('status', ''));
        $year = trim((string) $request->query('year', ''));
        $month = trim((string) $request->query('month', ''));
        $perPage = (int) $request->query('per_page', 8);

        $query = PayrollPeriod::withCount('payslips')->orderByDesc('start_date')->orderByDesc('end_date');

        if ($year !== '' && is_numeric($year)) {
            $query->whereYear('start_date', (int) $year);
        }

        if ($month !== '' && is_numeric($month)) {
            $query->whereMonth('start_date', (int) $month);
        }

        if ($status !== '' && in_array($status, ['open', 'closed'], true)) {
            $query->where('status', $status);
        }

        $periods = $query->paginate(max(1, min($perPage, 100)))->withQueryString();

        $stats = [
            'total' => PayrollPeriod::count(),
            'open' => PayrollPeriod::where('status', PayrollPeriodStatus::Open->value)->count(),
            'closed' => PayrollPeriod::where('status', PayrollPeriodStatus::Closed->value)->count(),
            'total_amount' => (float) Payslip::sum('net_amount'),
        ];

        return $this->ok('Payroll periods fetched successfully.', [
            ...$periods->toArray(),
            'stats' => $stats,
        ]);
    }

    /**
     * Show a payroll period with all its payslips.
     */
    public function showPeriod(Request $request, string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll period ID');
        }

        $period = PayrollPeriod::find($id);

        if ($period === null) {
            return $this->notFound('Payroll period not found.');
        }

        $payslips = Payslip::with(self::PAYSLIP_RELATIONS)
            ->where('payroll_period_id', $period->id)
            ->orderBy('role_id')
            ->orderByDesc('gross_amount')
            ->get();

        $start = Carbon::parse($period->start_date)->startOfDay();
        $end = Carbon::parse($period->end_date)->endOfDay();

        // Every disbursement request ever raised for this period, newest first,
        // paginated (8 per page) with its full workflow trail so the page can
        // show the lifetime of each.
        $page = max(1, (int) $request->query('page', 1));

        $disbursements = CashDisbursementRequest::with([
            'employee',
            'reviewedBy',
            'formGeneratedBy',
            'completedBy',
            'updates',
            'updates.editedBy',
        ])
            ->withSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            )
            ->where('payroll_period_id', $period->id)
            ->latest()
            ->paginate(8, ['*'], 'page', $page);

        // The request still in flight — one that was cancelled or rejected no
        // longer blocks a fresh request. Queried separately since the active
        // request may not sit on the current page.
        $activeDisbursement = $this->periodDisbursement($period->id);

        return $this->ok('Payroll period fetched successfully.', [
            'period' => $period,
            'payslips' => $payslips,
            'roles_without_pay_rate' => $this->rolesWithoutPayRate($start, $end),
            'disbursement_request' => $activeDisbursement,
            'disbursement_requests' => [
                ...$disbursements->toArray(),
            ],
            // The cash still on hand across every disbursed request for the
            // period — the pool payslips are settled from.
            'disbursement_available_balance' => $this->periodAvailableBalance($period->id),
        ]);
    }

    /**
     * The active cash disbursement request raised for a payroll period, if any.
     *
     * Cancelled / rejected requests no longer count, so a fresh one may be
     * raised after the previous attempt was dropped.
     */
    private function periodDisbursement(string $periodId): ?CashDisbursementRequest
    {
        return CashDisbursementRequest::with(['employee', 'reviewedBy'])
            ->withSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            )
            ->where('payroll_period_id', $periodId)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->latest()
            ->first();
    }

    /**
     * Sync the draft payslips of every payroll role in the period.
     *
     * Roles without a pay rate covering the period cannot be priced, so they
     * are skipped and reported back — the period details page shows them as a
     * note so the user knows why they have no payslip.
     */
    public function sync(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll period ID');
        }

        $period = PayrollPeriod::find($id);
        if ($period === null) {
            return $this->notFound('Payroll period not found.');
        }

        $start = Carbon::parse($period->start_date)->startOfDay();
        $end = Carbon::parse($period->end_date)->endOfDay();

        $rolesWithoutPayRate = [];
        $payslips = collect();

        try {
            foreach ($this->payrollRoles() as $role) {
                if (! $this->roleHasPayRate($role, $start, $end)) {
                    $rolesWithoutPayRate[] = $this->roleSummary($role);

                    continue;
                }

                $payslips = $payslips->merge($this->syncDraftPayrolls($role, $period));
            }
        } catch (CustomValidationException $exception) {
            return $this->payRateUnprocessable($exception);
        } catch (Throwable $throwable) {
            Log::error('Failed to sync payslip drafts', [
                'message' => $throwable->getMessage(),
                'period_id' => $id,
            ]);

            return $this->internalServerError('Something went wrong while syncing the payslip drafts.');
        }

        return $this->ok('Payslips synced successfully.', [
            'period' => $period,
            'payslips' => $payslips->values(),
            'roles_without_pay_rate' => $rolesWithoutPayRate,
        ]);
    }

    public function updatePeriod(Request $request, string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll period ID');
        }

        $period = PayrollPeriod::find($id);

        if ($period === null) {
            return $this->notFound('Payroll period not found.');
        }

        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['Closed payroll periods cannot be updated.']],
            ]);
        }

        // Once a payslip in the period has been finalized it is locked, so the
        // period's dates can no longer move out from under it.
        $hasFinalizedPayslip = Payslip::where('payroll_period_id', $period->id)
            ->whereIn('status', [PayrollStatus::Finalized->value, PayrollStatus::Received->value])
            ->exists();

        if ($hasFinalizedPayslip) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['This payroll period cannot be updated because it already has a finalized payslip.']],
            ]);
        }

        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();

        $overlaps = PayrollPeriod::query()
            ->where('id', '!=', $period->id)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();

        if ($overlaps) {
            return $this->unprocessableEntity([
                'message' => 'This range overlaps another payroll period.',
                'errors' => ['start_date' => ['This range overlaps another payroll period.']],
            ]);
        }

        $period->start_date = $start->toDateString();
        $period->end_date = $end->toDateString();
        $period->save();

        return $this->ok('Payroll period updated successfully.', $period);
    }

    /**
     * A single payslip with its employee, priced tasks and deductions. The
     * role comes through the payslip's period, which belongs to one role.
     * Powers the Payslip Details page.
     */
    public function show(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payslip ID');
        }

        $payslip = Payslip::with([
            'employee',
            'payrollPeriod',
            'role',
            'deductions',
            'payslipItems' => fn ($query) => $query->with('source')->orderBy('created_at'),
        ])->find($id);

        if ($payslip === null) {
            return $this->notFound('Payslip not found.');
        }

        // Attach the casket behind each manufacturing task so the breakdown can
        // name it (and its per-casket rate), and the funeral case behind each
        // interment assignment so the breakdown can name it.
        $payslip->payslipItems->each(function ($item) {
            if ($item->source instanceof ManufacturedCasket) {
                $item->source->loadMissing('casketRequest.casket');
            }

            if ($item->source instanceof IntermentAssignment) {
                $item->source->loadMissing('funeralCase');
            }
        });

        // Carry the period's released-cash pool onto its payload so the page can
        // hide the settle action when the net pay cannot be covered.
        if ($payslip->payrollPeriod !== null) {
            $payslip->payrollPeriod->setAttribute(
                'disbursement_available_balance',
                $this->periodAvailableBalance($payslip->payroll_period_id)
            );
        }

        return $this->ok('Payslip fetched successfully.', $payslip);
    }

    /**
     * Generate the draft payslips of every payroll role that has an active
     * pay rate over the selected period.
     *
     * Roles without a pay rate are skipped and reported back so the caller can
     * tell the user which roles will not produce a payslip.
     */
    public function generate(GeneratePayrollRequest $request): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        $data = $request->validated();

        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();

        [$period, $boundaryError] = $this->resolvePeriodBoundaryGlobal($start, $end, requireExisting: false);

        if ($boundaryError !== null) {
            return $boundaryError;
        }

        if ($period === null) {
            $period = PayrollPeriod::firstOrCreate(
                [
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                ],
                ['status' => PayrollPeriodStatus::Open->value],
            );
        }

        $rolesWithoutPayRate = $this->rolesWithoutPayRate($start, $end);

        if (! empty($rolesWithoutPayRate)) {
            $names = collect($rolesWithoutPayRate)->pluck('display_name')->implode(', ');

            return $this->unprocessableEntity([
                'message' => "No active pay rate for: {$names}. Please set pay rates before generating payroll.",
                'errors' => ['pay_rate' => ["No active pay rate for: {$names}. Please set pay rates before generating payroll."]],
            ]);
        }

        $allPayslips = collect();

        try {
            foreach ($this->payrollRoles() as $role) {
                $allPayslips = $allPayslips->merge($this->syncDraftPayrolls($role, $period));
            }
        } catch (CustomValidationException $exception) {
            return $this->payRateUnprocessable($exception);
        } catch (Throwable $throwable) {
            Log::error('Failed to generate payslip drafts', [
                'message' => $throwable->getMessage(),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ]);

            return $this->internalServerError('Something went wrong while generating the payslip drafts.');
        }

        return $this->created('Payslip drafts generated successfully.', [
            'period' => $period,
            'payslips' => $allPayslips->values(),
            'roles_without_pay_rate' => $rolesWithoutPayRate,
        ]);
    }

    /**
     * Replace the deduction line items of a draft payslip with the submitted list.
     */
    public function updateDeductions(UpdatePayrollDeductionsRequest $request, string $id): JsonResponse
    {
        return $this->updateAdjustments(
            $id,
            $request->validated('deductions'),
            'Payslip deductions updated successfully.',
        );
    }

    /**
     * Shared guard + persistence for a payslip's deduction list.
     *
     * Only draft payslips can change, row ids must belong to this payslip, and
     * the cached totals and net pay are recomputed from the saved rows.
     *
     * @param  array<int, array{id?: string|null, name: string, amount: float|int|string}>  $rows
     */
    private function updateAdjustments(string $id, array $rows, string $message): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payslip ID');
        }

        $payslip = Payslip::find($id);

        if (! $payslip) {
            return $this->notFound('Payslip not found.');
        }

        if (! $payslip->isDraft()) {
            return $this->unprocessableEntity([
                'message' => 'Only draft payslips can be edited.',
                'errors' => ['status' => ['Only draft payslips can be edited.']],
            ]);
        }

        $submittedIds = collect($rows)->pluck('id')->filter()->unique()->values();

        if ($submittedIds->isNotEmpty()) {
            $known = $payslip->deductions()->whereIn('id', $submittedIds->all())->pluck('id');

            if ($known->count() !== $submittedIds->count()) {
                return $this->unprocessableEntity([
                    'message' => 'One or more of the selected rows no longer exist.',
                    'errors' => ['deductions' => ['One or more of the selected rows no longer exist.']],
                ]);
            }
        }

        // Deductions may never push the net pay below zero. The submitted list
        // is what the payslip will hold once saved, so its total is compared
        // against the gross pay up front.
        $gross = round((float) $payslip->gross_amount, 2);
        $submittedTotal = round((float) collect($rows)->sum('amount'), 2);

        if ($submittedTotal > $gross) {
            $message = 'The total deductions (₱'.number_format($submittedTotal, 2).') cannot exceed the gross pay (₱'.number_format($gross, 2).'). Net pay cannot be negative.';

            return $this->unprocessableEntity([
                'message' => $message,
                'errors' => ['deductions' => [$message]],
            ]);
        }

        DB::transaction(function () use ($payslip, $rows) {
            $this->syncAdjustments($payslip, $rows);
            $this->recalculateAdjustments($payslip);
        });

        return $this->ok($message, $payslip->fresh()->load(self::PAYSLIP_RELATIONS));
    }

    /**
     * Persist the deduction list.
     *
     * Rows that carry an id are updated in place so their identity survives, new
     * rows are created and anything left out of the list is removed — which is
     * how the dialog both adds several rows and deletes one.
     *
     * @param  array<int, array{id?: string|null, name: string, amount: float|int|string}>  $rows
     */
    private function syncAdjustments(Payslip $payslip, array $rows): void
    {
        $kept = [];

        foreach ($rows as $row) {
            $attributes = [
                'name' => trim((string) $row['name']),
                'amount' => round((float) $row['amount'], 2),
            ];

            $existing = isset($row['id']) && $row['id'] !== null
                ? $payslip->deductions()->whereKey($row['id'])->first()
                : null;

            if ($existing !== null) {
                $existing->update($attributes);
                $kept[] = $existing->id;

                continue;
            }

            $kept[] = $payslip->deductions()->create($attributes)->id;
        }

        $query = $payslip->deductions();

        $kept === [] ? $query->delete() : $query->whereNotIn('id', $kept)->delete();
    }

    /**
     * Recompute the deduction total and the resulting net pay from the saved
     * adjustment line items, then persist the payslip.
     */
    private function recalculateAdjustments(Payslip $payslip): void
    {
        $payslip->total_deductions = round((float) $payslip->deductions()->sum('amount'), 2);
        $payslip->recalculateNet();
        $payslip->save();
    }

    /**
     * Finalize a draft payslip so it becomes read-only and assign its unique
     * payslip number (PYN-YYYY-000001).
     */
    public function finalize(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payslip ID');
        }

        $payslip = Payslip::find($id);

        if (! $payslip) {
            return $this->notFound('Payslip not found.');
        }

        if (! $payslip->isDraft()) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['Only draft payslips can be finalized.']],
            ]);
        }

        $payslip->status = PayrollStatus::Finalized->value;

        if ($payslip->payslip_number === null) {
            $payslip->payslip_number = $this->generateUniqueNumber('payslip_number', 'PYN-');
        }

        $payslip->save();

        // Once the last obligation is finalized the period's cash disbursement
        // is raised for the administrators to review automatically.
        $period = PayrollPeriod::find($payslip->payroll_period_id);
        $autoDisbursed = $period !== null && $this->autoDisburseIfAllFinalized($period);

        $message = $autoDisbursed
            ? 'Payslip finalized successfully. All payslips are finalized — a cash disbursement request was raised automatically.'
            : 'Payslip finalized successfully.';

        return $this->ok($message, $payslip->load(self::PAYSLIP_RELATIONS));
    }

    /**
     * Finalize every draft payslip in a payroll period in one go.
     */
    public function finalizeAll(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll period ID');
        }

        $period = PayrollPeriod::find($id);

        if (! $period) {
            return $this->notFound('Payroll period not found.');
        }

        $finalized = 0;

        DB::transaction(function () use ($period, &$finalized) {
            $drafts = Payslip::where('payroll_period_id', $period->id)
                ->where('status', PayrollStatus::Draft->value)
                ->get();

            foreach ($drafts as $payslip) {
                $payslip->status = PayrollStatus::Finalized->value;

                if ($payslip->payslip_number === null) {
                    $payslip->payslip_number = $this->generateUniqueNumber('payslip_number', 'PYN-');
                }

                $payslip->save();
                $finalized++;
            }
        });

        // Once every obligation is finalized the period's cash disbursement is
        // raised for the administrators to review automatically.
        $autoDisbursed = $this->autoDisburseIfAllFinalized($period);

        $message = $finalized > 0
            ? 'Finalized '.$finalized.' payslip'.($finalized === 1 ? '' : 's').'.'
            : 'No draft payslips to finalize.';

        if ($autoDisbursed) {
            $message .= ' All payslips are finalized — a cash disbursement request was raised automatically.';
        }

        return $this->ok($message, ['finalized' => $finalized]);
    }

    /**
     * Mark a finalized payslip as received, recording the date it was received
     * (the caller may pass one; it defaults to today). The payslip flips to
     * "received". Once every payslip in the period is settled, the period
     * auto-closes.
     */
    public function markReceived(Request $request, string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payslip ID');
        }

        $validated = $request->validate([
            'received_at' => ['nullable', 'date', 'date_format:Y-m-d'],
        ]);

        $payslip = Payslip::find($id);

        if (! $payslip) {
            return $this->notFound('Payslip not found.');
        }

        if (! $payslip->isFinalized()) {
            return $this->unprocessableEntity([
                'errors' => ['status' => ['Only finalized payslips can be marked as received.']],
            ]);
        }

        // A payslip that still owes money can only be settled once the period's
        // cash has actually been released, and only while there is enough of it
        // left across every disbursed request to cover the net pay. A zero-net
        // payslip owes nothing, so it can be marked received straight away and
        // the period auto-closes.
        if ((float) $payslip->net_amount > 0) {
            $hasDisbursed = CashDisbursementRequest::where('payroll_period_id', $payslip->payroll_period_id)
                ->whereNotNull('disbursed_at')
                ->exists();

            if (! $hasDisbursed) {
                return $this->unprocessableEntity([
                    'errors' => ['disbursement' => ['The payroll period cash disbursement must be disbursed before payslips can be marked as received.']],
                ]);
            }

            $available = $this->periodAvailableBalance($payslip->payroll_period_id);

            if ((float) $payslip->net_amount > $available) {
                return $this->unprocessableEntity([
                    'errors' => [
                        'disbursement' => [
                            'Not enough disbursed cash to cover this payslip. Its net pay of ₱'.number_format((float) $payslip->net_amount, 2).' exceeds the available balance of ₱'.number_format($available, 2).'.',
                        ],
                    ],
                ]);
            }
        }

        DB::transaction(function () use ($payslip, $validated) {
            $payslip->status = PayrollStatus::Received->value;
            $payslip->received_at = $validated['received_at'] ?? now()->toDateString();
            $payslip->save();

            // The cash paid out for this payslip leaves the period's
            // disbursements, so their balances are drawn down by the net amount
            // (oldest funding request first).
            $this->drawDownPeriodDisbursements($payslip->payroll_period_id, (float) $payslip->net_amount);

            // Auto-close the period once every payslip in it is settled.
            $this->closePeriodIfSettled($payslip->payroll_period_id);
        });

        $payslip = $payslip->fresh();
        $period = $payslip ? PayrollPeriod::find($payslip->payroll_period_id) : null;

        $message = $period?->status === PayrollPeriodStatus::Closed->value
            ? 'Payslip marked as received. All payslips are settled — payroll period closed.'
            : 'Payslip marked as received.';

        return $this->ok($message, $payslip->load(self::PAYSLIP_RELATIONS));
    }

    /**
     * The total spendable balance of a period's cash disbursements — only the
     * requests whose funds were actually released count. Mirrors the
     * pay-on-purchase funding pool, so payroll payslips are settled from the
     * same released cash.
     */
    private function periodAvailableBalance(string $periodId): float
    {
        return (float) CashDisbursementRequest::where('payroll_period_id', $periodId)
            ->whereIn('status', ['disbursed', 'completed'])
            ->sum('balance');
    }

    /**
     * Reduce a period's funding disbursement balances by the paid amount,
     * oldest first. Marking a payslip as received means that cash is now in the
     * employee's hands, so it is no longer part of the disbursement's balance.
     */
    private function drawDownPeriodDisbursements(string $periodId, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $remaining = $amount;

        $disbursements = CashDisbursementRequest::where('payroll_period_id', $periodId)
            ->whereIn('status', ['disbursed', 'completed'])
            ->where('balance', '>', 0)
            ->orderBy('created_at')
            ->get();

        foreach ($disbursements as $disbursement) {
            if ($remaining <= 0) {
                break;
            }

            $applied = min((float) $disbursement->balance, $remaining);

            $disbursement->update([
                'balance' => round((float) $disbursement->balance - $applied, 2),
            ]);

            $remaining -= $applied;
        }
    }

    /**
     * Close the payroll period once every payslip in it is settled
     * (received or void).
     */
    private function closePeriodIfSettled(string $periodId): void
    {
        $period = PayrollPeriod::find($periodId);

        if (! $period || $period->status === PayrollPeriodStatus::Closed->value) {
            return;
        }

        $unsettled = Payslip::query()
            ->where('payroll_period_id', $period->id)
            ->whereNotIn('status', [
                PayrollStatus::Received->value,
                PayrollStatus::Void->value,
            ])
            ->count();

        if ($unsettled > 0) {
            return;
        }

        $period->status = PayrollPeriodStatus::Closed->value;
        $period->closed_at = now();
        $period->save();
    }

    /**
     * Download a payslip as a PDF.
     */
    public function downloadPdf(string $id): Response
    {
        if (! $this->canManagePayroll()) {
            abort(403, 'You are not allowed to download this payslip.');
        }

        if (! Str::isUuid($id)) {
            abort(400, 'Invalid payslip ID');
        }

        $payslip = Payslip::with([
            'employee',
            'payrollPeriod',
            'role',
            'deductions',
            'payslipItems.source',
        ])->find($id);

        abort_unless($payslip, 404, 'Payslip not found');

        $payslip->payslipItems->each(function ($item) {
            if ($item->source instanceof ManufacturedCasket) {
                $item->source->loadMissing('casketRequest.casket');
            }

            if ($item->source instanceof IntermentAssignment) {
                $item->source->loadMissing('funeralCase');
            }
        });

        $pdf = Pdf::loadView('pdfs.payslip', [
            'payslip' => $payslip,
        ])->setPaper('a4', 'portrait');

        return $pdf->download(($payslip->payslip_number ?? 'payslip').'.pdf');
    }

    /**
     * Build a unique reference number such as PYN-2026-000001 —
     * sequences are derived from how many already exist and
     * a do/while loop keeps re-issuing until the number is free.
     */
    private function generateUniqueNumber(string $column, string $prefix): string
    {
        $fullPrefix = $prefix.now()->format('Y').'-';

        $sequence = (int) Payslip::query()
            ->where($column, 'like', $fullPrefix.'%')
            ->count() + 1;

        do {
            $number = $fullPrefix.Str::padLeft((string) $sequence, 6, '0');
            $sequence++;
        } while (Payslip::where($column, $number)->exists());

        return $number;
    }

    /**
     * Close a payslip period manually.
     */
    public function closePeriod(string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid period ID');
        }

        $period = PayrollPeriod::find($id);

        if (! $period) {
            return $this->notFound('Payroll period not found.');
        }

        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return $this->badRequest('Payroll period is already closed.');
        }

        $unsettledPayslips = Payslip::query()
            ->where('payroll_period_id', $period->id)
            ->whereNotIn('status', [
                PayrollStatus::Received->value,
                PayrollStatus::Void->value,
            ])
            ->count();

        if ($unsettledPayslips > 0) {
            return $this->badRequest(
                $unsettledPayslips === 1
                    ? 'Cannot close this payroll period: 1 payslip has not been received yet.'
                    : "Cannot close this payroll period: {$unsettledPayslips} payslips have not been received yet."
            );
        }

        $period->status = PayrollPeriodStatus::Closed->value;
        $period->closed_at = now();
        $period->save();

        return $this->ok('Payroll period closed successfully.', $period);
    }

    /**
     * Raise a cash disbursement request for a payroll period.
     *
     * Only allowed once every payslip in the period is finalized, and at most
     * one request may be awaiting release at a time. When cash has already been
     * released, this only tops the pool up by the shortfall against the unpaid
     * payslips, so the workers are never funded twice.
     */
    public function requestDisbursement(Request $request, string $id): JsonResponse
    {
        if (! $this->canManagePayroll()) {
            return $this->unauthorized();
        }

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payroll period ID');
        }

        $period = PayrollPeriod::find($id);

        if ($period === null) {
            return $this->notFound('Payroll period not found.');
        }

        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return $this->unprocessableEntity([
                'message' => 'Closed payroll periods cannot request a disbursement.',
                'errors' => ['period' => ['Closed payroll periods cannot request a disbursement.']],
            ]);
        }

        $employee = Auth::user()?->employee;

        if ($employee === null) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        // Every payslip that represents an obligation must be finalized before
        // its cash can be requested.
        $payslips = Payslip::query()
            ->where('payroll_period_id', $period->id)
            ->whereNotIn('status', [PayrollStatus::Void->value])
            ->get();

        if ($payslips->isEmpty()) {
            return $this->unprocessableEntity([
                'message' => 'This payroll period has no payslips to disburse.',
                'errors' => ['period' => ['This payroll period has no payslips to disburse.']],
            ]);
        }

        if ($payslips->contains(fn (Payslip $payslip) => $payslip->status === PayrollStatus::Draft->value)) {
            return $this->unprocessableEntity([
                'message' => 'All payslips must be finalized before requesting a disbursement.',
                'errors' => ['period' => ['All payslips must be finalized before requesting a disbursement.']],
            ]);
        }

        // Only one request may be in flight: one that has not been released yet
        // already covers the shortfall, so a second would double-fund it.
        $active = $this->periodDisbursement($period->id);

        if ($active !== null && ! in_array($active->status, ['disbursed', 'completed'], true)) {
            return $this->unprocessableEntity([
                'message' => 'A cash disbursement request for this payroll period is already awaiting release.',
                'errors' => ['period' => ['A cash disbursement request for this payroll period is already awaiting release.']],
            ]);
        }

        // Cash already released and still on hand for the period.
        $available = $this->periodAvailableBalance($period->id);

        // Still to be paid: the net of every finalized (not yet received)
        // payslip. Received payslips have already been drawn from the pool.
        $outstanding = round((float) $payslips
            ->filter(fn (Payslip $payslip) => $payslip->status === PayrollStatus::Finalized->value)
            ->sum('net_amount'), 2);

        if ($outstanding <= 0) {
            return $this->unprocessableEntity([
                'message' => 'This payroll period has no unpaid payslips to disburse.',
                'errors' => ['period' => ['This payroll period has no unpaid payslips to disburse.']],
            ]);
        }

        if ($available >= $outstanding) {
            return $this->unprocessableEntity([
                'message' => 'The released cash for this payroll period already covers its outstanding payslips.',
                'errors' => ['period' => ['The released cash for this payroll period already covers its outstanding payslips.']],
            ]);
        }

        $validated = $request->validate([
            'required_disbursement_date' => ['required', 'date', 'date_format:Y-m-d', 'after_or_equal:today'],
            // Payroll is paid out in cash only.
            'payment_method' => ['required', 'in:cash'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        // Request only the shortfall so the pool is never funded twice.
        $total = round($outstanding - $available, 2);

        try {
            $disbursement = $this->createPeriodDisbursement(
                $period,
                $employee,
                $total,
                $validated['required_disbursement_date'],
                $validated['payment_method'],
                $validated['remarks'] ?? null,
            );
        } catch (Throwable $throwable) {
            Log::error('Failed to create payroll cash disbursement request', [
                'message' => $throwable->getMessage(),
                'period_id' => $period->id,
            ]);

            return $this->internalServerError('Something went wrong while creating the cash disbursement request.');
        }

        $disbursement = $disbursement->load(['employee', 'reviewedBy', 'updates']);

        return $this->created(
            'Cash disbursement request created successfully.',
            $disbursement
        );
    }

    /**
     * Persist a payroll cash disbursement request for a period and open its
     * history trail. Shared by the manual request endpoint and the automatic
     * raise that follows finalizing every payslip.
     */
    private function createPeriodDisbursement(
        PayrollPeriod $period,
        Employee $employee,
        float $total,
        string $requiredDate,
        string $paymentMethod,
        ?string $remarks,
    ): CashDisbursementRequest {
        return DB::transaction(function () use ($period, $employee, $total, $requiredDate, $paymentMethod, $remarks) {
            $disbursement = CashDisbursementRequest::create([
                'request_number' => $this->generateDisbursementNumber(),
                'employee_id' => $employee->id,
                'payroll_period_id' => $period->id,
                'purpose' => sprintf(
                    'Payroll disbursement for %s to %s',
                    Carbon::parse($period->start_date)->format('M j, Y'),
                    Carbon::parse($period->end_date)->format('M j, Y'),
                ),
                'expense_category' => 'Payroll',
                'requested_amount' => $total,
                'required_disbursement_date' => $requiredDate,
                'payment_method' => $paymentMethod,
                'status' => 'pending',
                'remarks' => $remarks,
            ]);

            $this->recordDisbursementHistory($disbursement, $employee->id);

            return $disbursement;
        });
    }

    /**
     * Raise a period's cash disbursement request automatically once every
     * obligation payslip has been finalized.
     *
     * A no-op when the period is closed, a request already exists, a payslip is
     * still a draft, the net total is zero, or the actor has no employee
     * record. Payroll is always paid in cash, so the request defaults to cash
     * and today's required date.
     */
    private function autoDisburseIfAllFinalized(PayrollPeriod $period): bool
    {
        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return false;
        }

        // One active request per period is enough.
        if ($this->periodDisbursement($period->id) !== null) {
            return false;
        }

        $employee = Auth::user()?->employee;

        if ($employee === null) {
            return false;
        }

        $payslips = Payslip::query()
            ->where('payroll_period_id', $period->id)
            ->whereNotIn('status', [PayrollStatus::Void->value])
            ->get();

        if ($payslips->isEmpty()) {
            return false;
        }

        // Every obligation must be finalized — a draft or an already-settled
        // payslip means there is nothing new to disburse.
        if ($payslips->contains(fn (Payslip $payslip) => $payslip->status !== PayrollStatus::Finalized->value)) {
            return false;
        }

        $total = round((float) $payslips->sum('net_amount'), 2);

        if ($total <= 0) {
            return false;
        }

        try {
            $this->createPeriodDisbursement(
                $period,
                $employee,
                $total,
                now()->toDateString(),
                'cash',
                'Automatically raised after all payslips were finalized.',
            );
        } catch (Throwable $throwable) {
            Log::error('Failed to auto-create payroll cash disbursement request', [
                'message' => $throwable->getMessage(),
                'period_id' => $period->id,
            ]);

            return false;
        }

        return true;
    }

    /**
     * Unique reference for a payroll disbursement, formatted CDR-XXXXXXXX to
     * match the cash disbursement requests raised from the request module.
     */
    private function generateDisbursementNumber(): string
    {
        do {
            $number = 'CDR-'.Str::upper(Str::random(8));
        } while (CashDisbursementRequest::where('request_number', $number)->exists());

        return $number;
    }

    /**
     * Opening entry of the request's history trail, mirroring the cash request
     * module so the trail reads the same wherever the request is viewed.
     */
    private function recordDisbursementHistory(CashDisbursementRequest $disbursement, string $employeeId): void
    {
        $changes = [
            ['field' => 'purpose', 'label' => 'Purpose', 'from' => null, 'to' => $disbursement->purpose],
            ['field' => 'expense_category', 'label' => 'Category', 'from' => null, 'to' => $disbursement->expense_category],
            ['field' => 'requested_amount', 'label' => 'Amount requested', 'from' => null, 'to' => '₱'.number_format((float) $disbursement->requested_amount, 2)],
            ['field' => 'required_disbursement_date', 'label' => 'Required date', 'from' => null, 'to' => Carbon::parse($disbursement->required_disbursement_date)->format('M j, Y')],
            ['field' => 'payment_method', 'label' => 'Payment method', 'from' => null, 'to' => match ($disbursement->payment_method) {
                'cash' => 'Cash',
                'cheque' => 'Cheque',
                'bank_transfer' => 'Bank Transfer',
                'online' => 'Online Payment',
                default => $disbursement->payment_method,
            }],
        ];

        if ($disbursement->remarks !== null) {
            $changes[] = ['field' => 'remarks', 'label' => 'Remarks', 'from' => null, 'to' => $disbursement->remarks];
        }

        CashRequestUpdate::create([
            'requestable_type' => $disbursement->getMorphClass(),
            'requestable_id' => $disbursement->getKey(),
            'edited_by' => $employeeId,
            'action' => 'created',
            'status' => $disbursement->status,
            'changes' => $changes,
            'note' => null,
        ]);
    }

    /**
     * Add any missing task items to a role's draft payslips for a period.
     *
     * Tasks are collected per worker from the period's date range: a draft
     * payslip is created for a worker who does not have one yet, missing items
     * are appended and each payslip's totals are recalculated. Tasks that have
     * already been priced (unique source_type + source_id + role_id) are
     * skipped, so the call is idempotent. Finalized or paid payslips are locked
     * and left untouched. Only the role's own payslips are returned.
     *
     * @return Collection<int, Payslip>
     */
    private function syncDraftPayrolls(Role $role, PayrollPeriod $period): Collection
    {
        $periodStart = Carbon::parse($period->start_date)->startOfDay();
        $periodEnd = Carbon::parse($period->end_date)->endOfDay();

        $tasks = $this->tasksForRole($role, $periodStart, $periodEnd);

        return DB::transaction(function () use ($role, $period, $tasks) {
            foreach ($tasks->groupBy(fn (Model $task) => $this->taskEmployeeId($role, $task)) as $employeeId => $employeeTasks) {
                if ($employeeId === null || $employeeId === '') {
                    continue;
                }

                $payslip = Payslip::firstOrCreate(
                    [
                        'payroll_period_id' => $period->id,
                        'employee_id' => $employeeId,
                    ],
                    [
                        'role_id' => $role->id,
                        'status' => PayrollStatus::Draft->value,
                    ],
                );

                if (! $payslip->role_id) {
                    $payslip->role_id = $role->id;
                }

                // A payslip number is issued the moment the draft is created,
                // even before the payslip is finalized.
                if ($payslip->payslip_number === null) {
                    $payslip->payslip_number = $this->generateUniqueNumber('payslip_number', 'PYN-');
                }

                if ($payslip->isDirty()) {
                    $payslip->save();
                }

                // Refreshing only ever touches drafts; finalized or paid payslips are locked.
                if (! $payslip->isDraft()) {
                    continue;
                }

                // Re-price from the rates in effect now: drop the itemised lines
                // and rebuild them from the tasks in scope, so a pay-rate change
                // (or a re-worded body-retrieval record) is picked up on sync.
                $payslip->payslipItems()->delete();

                foreach ($employeeTasks as $task) {
                    $this->createItemForTask($payslip, $role, $task);
                }

                $this->recalculateTotals($payslip);

                $this->applyCashAdvanceDeductions($payslip);
                $this->recalculateTotals($payslip);
            }

            return Payslip::with(self::PAYSLIP_RELATIONS)
                ->where('payroll_period_id', $period->id)
                ->where('role_id', $role->id)
                ->orderByDesc('gross_amount')
                ->get();
        });
    }

    /**
     * Finished tasks for the role's period.
     *
     * Each payroll role draws its tasks from a different source. Drivers are
     * paid by the hour for a body retrieval (retrieved_at → arrived_at), while
     * carpenters, painters and designers are paid per manufactured casket —
     * using the completion timestamp for their own stage (carpented / painted /
     * designed) as the date the task was finished.
     *
     * @return Collection<int, Model>
     */
    private function tasksForRole(Role $role, Carbon $periodStart, Carbon $periodEnd): Collection
    {
        $sources = $this->taskSources($role);

        if ($sources === []) {
            return collect();
        }

        // A role may draw finished tasks from more than one source — a driver
        // is paid for both body retrievals and interment assignments.
        return collect($sources)->flatMap(function (array $source) use ($role, $periodStart, $periodEnd) {
            [$model, $employeeColumn, $timestampColumn, $startColumn] = $source;

            $query = $model::query()
                ->whereNotNull($employeeColumn)
                ->whereNotNull($timestampColumn)
                ->whereBetween($timestampColumn, [$periodStart, $periodEnd]);

            // Hourly roles need the start of the shift to count the hours worked.
            if ($startColumn !== null) {
                $query->whereNotNull($startColumn);
            }

            // Manufacturing rates are priced per casket, so the casket must tag
            // along with each finished task.
            if (RoleName::isManufacturingRole($role->name)) {
                $query->with('casketRequest');
            }

            return $query->get();
        });
    }

    /**
     * Task source for a payroll role as
     * [model, employee column, completion column, start column].
     *
     * The completion column holds the timestamp at which the worker finished the
     * task; it decides both which pay rate applies and, for shift work such as
     * body retrieval, whether the task was night work. The start column is only
     * set for hourly roles — it marks the beginning of the shift whose hours
     * are being paid.
     *
     * @return array<int, array{0: class-string<Model>, 1: string, 2: string, 3: string|null}>
     */
    private function taskSources(Role $role): array
    {
        return match ($role->name) {
            // A driver is paid by the hour for a body retrieval
            // (retrieved_at → arrived_at) and for an interment assignment
            // (picked_up_at → completed_at).
            RoleName::Driver->value => [
                [BodyRetrievalRecord::class, 'driver_id', 'arrived_at', 'retrieved_at'],
                [IntermentAssignment::class, 'driver_id', 'completed_at', 'picked_up_at'],
            ],
            RoleName::Carpenter->value => [
                [ManufacturedCasket::class, 'created_by', 'carpented', null],
            ],
            RoleName::Painter->value => [
                [ManufacturedCasket::class, 'painted_by', 'painted', null],
            ],
            RoleName::Designer->value => [
                [ManufacturedCasket::class, 'designed_by', 'designed', null],
            ],
            default => [],
        };
    }

    /**
     * The task source whose model matches the given task.
     *
     * @return array{0: class-string<Model>, 1: string, 2: string, 3: string|null}|null
     */
    private function sourceForTask(Role $role, Model $task): ?array
    {
        foreach ($this->taskSources($role) as $source) {
            if ($task instanceof $source[0]) {
                return $source;
            }
        }

        return null;
    }

    /**
     * The employee who completed a task.
     */
    private function taskEmployeeId(Role $role, Model $task): ?string
    {
        $source = $this->sourceForTask($role, $task);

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
        $source = $this->sourceForTask($role, $task);

        return $source === null ? null : $task->{$source[2]};
    }

    /**
     * The casket a manufactured task produced. Manufacturing pay rates are
     * tied to the casket, so a task cannot be priced without one.
     */
    private function taskCasketId(Model $task): ?int
    {
        if (! $task instanceof ManufacturedCasket) {
            return null;
        }

        $task->loadMissing('casketRequest');

        $casketId = $task->casketRequest?->casket_id;

        return $casketId === null ? null : (int) $casketId;
    }

    /**
     * A human description of a manufacturing task, used in the "no pay rate"
     * error so the message names the casket that needs a rate.
     */
    private function taskDescription(Model $task): string
    {
        if ($task instanceof ManufacturedCasket) {
            $task->loadMissing('casketRequest.casket');
            $casket = $task->casketRequest?->casket;

            if ($casket !== null) {
                return $casket->name;
            }
        }

        return 'this task';
    }

    /**
     * Persist the payslip line(s) for a task, if it is not already priced.
     *
     * Per-task roles (manufacturing) are paid their flat rate once per finished
     * task. Drivers are hourly: the shift is split across the day/night windows
     * so only the hours actually worked inside the night window draw the night
     * rate. A 1pm → 9pm shift with night starting at 6pm therefore pays 5h at
     * the day rate and 3h at the night rate — for both body retrievals and
     * interment assignments.
     */
    private function createItemForTask(Payslip $payslip, Role $role, Model $task): void
    {
        $sourceId = (string) $task->getKey();

        $alreadyPaid = PayslipItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $sourceId)
            ->where('role_id', $role->id)
            ->exists();

        if ($alreadyPaid) {
            return;
        }

        // Manufacturing jobs are priced from the rate captured on the casket.
        if (RoleName::isManufacturingRole($role->name)) {
            $rate = $this->manufacturingRate($role, $task);

            if ($rate === null) {
                throw $this->missingPayRateError($role, $task);
            }

            $this->storePayslipItem($payslip, $role, $task, PayrollRateType::Flat->value, $rate, null, $rate);

            return;
        }

        // Hourly roles (drivers).
        [$dayRate, $nightRate] = $this->hourlyRates($role, $this->taskTimestamp($role, $task));

        if ($dayRate === null && $nightRate === null) {
            throw $this->missingPayRateError($role, $task);
        }

        $hours = $this->taskHours($role, $task) ?? 0.0;

        // No night premium configured — the whole shift is one flat rate.
        if ($nightRate === null || $hours <= 0) {
            $rate = $dayRate ?? $nightRate;

            $this->storePayslipItem($payslip, $role, $task, PayrollRateType::Flat->value, $rate, $hours, round($rate * $hours, 2));

            return;
        }

        // Otherwise split the shift so the night window is priced correctly.
        foreach ($this->shiftSegments($role, $task, $dayRate, $nightRate) as $segment) {
            $this->storePayslipItem(
                $payslip,
                $role,
                $task,
                $segment['rate_type'],
                $segment['rate'],
                $segment['hours'],
                $segment['amount'],
            );
        }
    }

    private function storePayslipItem(
        Payslip $payslip,
        Role $role,
        Model $task,
        string $rateType,
        float $rate,
        ?float $hours,
        float $amount,
    ): void {
        PayslipItem::create([
            'payslip_id' => $payslip->id,
            'source_type' => $task->getMorphClass(),
            'source_id' => (string) $task->getKey(),
            'role_id' => $role->id,
            'rate_type' => $rateType,
            'rate' => $rate,
            'hours_worked' => $hours,
            'amount' => $amount,
        ]);
    }

    private function missingPayRateError(Role $role, Model $task): CustomValidationException
    {
        $taskDate = $this->taskTimestamp($role, $task)?->toDateString() ?? 'the task date';
        $roleName = RoleName::tryFrom($role->name)?->displayName() ?? $role->name;

        $subject = RoleName::isManufacturingRole($role->name)
            ? $this->taskDescription($task)
            : $roleName;

        return new CustomValidationException(
            'pay_rate',
            "No pay rate is set for {$subject} covering {$taskDate}. Add a pay rate before generating payroll.",
        );
    }

    /**
     * Hours worked on a task, for hourly roles only (drivers): the span from
     * the shift's start to its completion — a body retrieval runs
     * retrieved_at → arrived_at, an interment assignment runs
     * picked_up_at → completed_at — rounded to two decimals. Per-task roles
     * return null and are paid their flat rate per finished task.
     */
    private function taskHours(Role $role, Model $task): ?float
    {
        $source = $this->sourceForTask($role, $task);

        if ($source === null || $source[3] === null) {
            return null;
        }

        $start = $task->{$source[3]};
        $end = $task->{$source[2]};

        if ($start === null || $end === null) {
            return null;
        }

        return max(0.0, round($start->diffInMinutes($end) / 60, 2));
    }

    /**
     * The flat rate stored on a manufactured casket for the role's stage
     * (carpenter / painter / designer). Null when the casket has no rate.
     */
    private function manufacturingRate(Role $role, Model $task): ?float
    {
        $column = match ($role->name) {
            RoleName::Carpenter->value => 'carpenter_rate',
            RoleName::Painter->value => 'painter_rate',
            RoleName::Designer->value => 'designer_rate',
            default => null,
        };

        $stored = $task instanceof ManufacturedCasket && $column !== null
            ? $task->{$column}
            : null;

        return $stored === null ? null : (float) $stored;
    }

    /**
     * The day + night hourly rates in effect on a date, from the role-wide pay
     * rate (drivers). Night is null when the rate carries no night premium.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function hourlyRates(Role $role, ?CarbonInterface $at): array
    {
        $date = $at?->toDateString();

        if ($date === null) {
            return [null, null];
        }

        $payRate = PayRate::query()
            ->where('role_id', $role->id)
            ->whereNull('casket_id')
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

        return [
            (float) $payRate->day_rate,
            $payRate->night_rate === null ? null : (float) $payRate->night_rate,
        ];
    }

    /**
     * Split a driver's shift into pay segments: only the minutes that fall
     * inside the configured night window (payroll_settings, default
     * 18:00 → 01:00) draw the night rate; the remainder draws the day rate.
     *
     * @return array<int, array{rate_type: string, rate: float, hours: float, amount: float}>
     */
    private function shiftSegments(Role $role, Model $task, float $dayRate, float $nightRate): array
    {
        $source = $this->sourceForTask($role, $task);

        if ($source === null || $source[3] === null) {
            return [];
        }

        $start = $task->{$source[3]};
        $end = $task->{$source[2]};

        if (! $start instanceof CarbonInterface || ! $end instanceof CarbonInterface) {
            return [];
        }

        if ($end->lessThanOrEqualTo($start)) {
            return [];
        }

        $settings = $this->payrollSettings();
        $nightStarts = $this->minutesOfDay($settings->night_starts);
        $nightEnds = $this->minutesOfDay($settings->night_ends);

        $totalMinutes = abs((float) $start->diffInMinutes($end));
        $nightMinutes = min($totalMinutes, $this->nightMinutesBetween($start, $end, $nightStarts, $nightEnds));
        $dayMinutes = max(0.0, $totalMinutes - $nightMinutes);

        $segments = [];

        if ($dayMinutes > 0) {
            $hours = round($dayMinutes / 60, 2);
            $segments[] = [
                'rate_type' => PayrollRateType::Day->value,
                'rate' => $dayRate,
                'hours' => $hours,
                'amount' => round($dayRate * $hours, 2),
            ];
        }

        if ($nightMinutes > 0) {
            $hours = round($nightMinutes / 60, 2);
            $segments[] = [
                'rate_type' => PayrollRateType::Night->value,
                'rate' => $nightRate,
                'hours' => $hours,
                'amount' => round($nightRate * $hours, 2),
            ];
        }

        return $segments;
    }

    /**
     * Minutes of [start, end] that fall inside the night window. The window may
     * wrap midnight (e.g. 18:00 → 01:00), so every day the shift touches is
     * checked and intersected with the shift.
     */
    private function nightMinutesBetween(CarbonInterface $start, CarbonInterface $end, int $nightStarts, int $nightEnds): float
    {
        $minutes = 0.0;
        $day = $start->copy()->startOfDay()->subDay();
        $lastDay = $end->copy()->startOfDay();

        for (; $day->lessThanOrEqualTo($lastDay); $day->addDay()) {
            $windowStart = $day->copy()->startOfDay()->addMinutes($nightStarts);
            $windowEnd = $nightStarts <= $nightEnds
                ? $day->copy()->startOfDay()->addMinutes($nightEnds)
                : $day->copy()->startOfDay()->addDay()->addMinutes($nightEnds);

            $from = $windowStart->greaterThan($start) ? $windowStart : $start->copy();
            $to = $windowEnd->lessThan($end) ? $windowEnd : $end->copy();

            if ($to->greaterThan($from)) {
                $minutes += abs((float) $from->diffInMinutes($to));
            }
        }

        return $minutes;
    }

    /** The night window, loaded once per request. */
    private ?PayrollSetting $payrollSettings = null;

    private function payrollSettings(): PayrollSetting
    {
        return $this->payrollSettings ??= PayrollSetting::current();
    }

    /**
     * A "HH:mm[:ss]" clock time expressed as minutes past midnight.
     */
    private function minutesOfDay(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    /**
     * Recompute task_count, gross_amount and net_amount from the payslip's items.
     *
     * The deduction line items are summed back in via
     * {@see recalculateAdjustments()}, so refreshing a draft never drops the
     * adjustments that were already applied to it.
     */
    private function recalculateTotals(Payslip $payslip): void
    {
        $items = $payslip->payslipItems()->get();

        // A driver's split shift produces one day line and one night line for a
        // single task, so count distinct tasks rather than line items.
        $payslip->task_count = $items
            ->unique(fn ($item) => $item->source_type.'|'.$item->source_id.'|'.$item->role_id)
            ->count();
        $payslip->gross_amount = round((float) $items->sum('amount'), 2);

        $this->recalculateAdjustments($payslip);
    }

    private function applyCashAdvanceDeductions(Payslip $payslip): void
    {
        $payslip->loadMissing('employee');

        if (! $payslip->employee_id) {
            return;
        }

        $advances = CashAdvanceRequest::query()
            ->where('employee_id', $payslip->employee_id)
            ->where('payment_status', 'ongoing')
            ->whereNotNull('actual_released_amount')
            ->orderBy('created_at')
            ->get();

        if ($advances->isEmpty()) {
            return;
        }

        foreach ($advances as $advance) {
            $alreadyApplied = $payslip->cashAdvanceRequests()
                ->wherePivot('cash_advance_request_id', $advance->id)
                ->exists();

            if ($alreadyApplied) {
                continue;
            }

            $balance = (float) $advance->actual_released_amount;
            $pivot = $payslip->cashAdvanceRequests()
                ->newPivotQuery()
                ->where('cash_advance_request_id', $advance->id)
                ->sum('amount');

            $remaining = $balance - (float) $pivot;
            if ($remaining <= 0) {
                continue;
            }

            $availableBefore = round((float) $payslip->gross_amount - (float) $payslip->total_deductions, 2);
            if ($availableBefore <= 0) {
                continue;
            }

            $deduct = min($remaining, $availableBefore);
            if ($deduct <= 0) {
                continue;
            }

            $payslip->cashAdvanceRequests()->attach($advance->id, ['amount' => round($deduct, 2)]);

            $payslip->deductions()->create([
                'name' => 'Cash Advance - '.$advance->advance_number,
                'amount' => round($deduct, 2),
            ]);
        }

        $this->settleFullyPaidAdvances($payslip->employee_id);
    }

    private function settleFullyPaidAdvances(string $employeeId): void
    {
        $advances = CashAdvanceRequest::query()
            ->where('employee_id', $employeeId)
            ->where('payment_status', 'ongoing')
            ->whereNotNull('actual_released_amount')
            ->get();

        foreach ($advances as $advance) {
            $totalPaid = DB::table('cash_advance_payslip')
                ->where('cash_advance_request_id', $advance->id)
                ->sum('amount');

            if ((float) $totalPaid >= round((float) $advance->actual_released_amount, 2) - 0.00001) {
                $advance->payment_status = 'paid';
                $advance->save();
            }
        }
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

    /**
     * The payroll roles in their canonical order: driver, carpenter, painter,
     * designer.
     *
     * @return Collection<int, Role>
     */
    private function payrollRoles(): Collection
    {
        $order = array_flip(RoleName::payrollRoles());

        return Role::whereIn('name', RoleName::payrollRoles())
            ->get()
            ->sortBy(fn (Role $role) => $order[$role->name] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * A role's identity, as sent to the frontend.
     *
     * @return array{id: int, name: string, display_name: string}
     */
    private function roleSummary(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'display_name' => $role->display_name ?? (RoleName::tryFrom($role->name)?->displayName() ?? $role->name),
        ];
    }

    /**
     * Whether the role's pay rates together cover the whole [start, end] range.
     *
     * Several windows may cover it in sequence — a rate ending Oct 31 and a new
     * one starting Nov 1 are continuous — so the check walks the windows instead
     * of demanding a single rate that spans the range.
     */
    private function roleHasPayRate(Role $role, Carbon $start, Carbon $end): bool
    {
        // Manufacturing roles are priced per casket, so a casket-bound rate
        // must exist; a driver's rate is role-wide (no casket).
        $isManufacturing = RoleName::isManufacturingRole($role->name);

        $rates = PayRate::where('role_id', $role->id)
            ->when(
                $isManufacturing,
                fn ($query) => $query->whereNotNull('casket_id'),
                fn ($query) => $query->whereNull('casket_id'),
            )
            ->orderBy('effective_from')
            ->get(['effective_from', 'effective_to']);

        // Nothing is covered before the range starts.
        $coveredUntil = $start->copy()->subDay();

        foreach ($rates as $rate) {
            $from = Carbon::parse($rate->effective_from);

            // A gap: this window begins after the day following what's covered.
            if ($from->greaterThan($coveredUntil->copy()->addDay())) {
                return false;
            }

            $to = $rate->effective_to !== null
                ? Carbon::parse($rate->effective_to)
                : null;

            if ($to === null) {
                return true; // open-ended — reaches the end
            }

            if ($to->greaterThan($coveredUntil)) {
                $coveredUntil = $to;
            }

            if ($coveredUntil->greaterThanOrEqualTo($end)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The payroll roles that have no pay rate covering the range.
     *
     * They cannot be priced, so no payslip is generated for them.
     *
     * @return array<int, array{id: int, name: string, display_name: string}>
     */
    private function rolesWithoutPayRate(Carbon $start, Carbon $end): array
    {
        return $this->payrollRoles()
            ->reject(fn (Role $role) => $this->roleHasPayRate($role, $start, $end))
            ->map(fn (Role $role) => $this->roleSummary($role))
            ->values()
            ->all();
    }

    /**
     * Resolve the period for the [start, end] range (global period).
     */
    private function resolvePeriodBoundaryGlobal(Carbon $start, Carbon $end, bool $requireExisting): array
    {
        $period = PayrollPeriod::query()
            ->whereDate('start_date', $start->toDateString())
            ->whereDate('end_date', $end->toDateString())
            ->first();

        if ($period === null) {
            if ($requireExisting) {
                $message = 'No payroll has been generated for this period yet.';

                return [null, $this->unprocessableEntity([
                    'message' => $message,
                    'errors' => ['start_date' => [$message]],
                ])];
            }

            $overlaps = PayrollPeriod::query()
                ->whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->exists();

            if ($overlaps) {
                $message = 'This range overlaps another payroll period. Adjust the dates so they fall outside of it.';

                return [null, $this->unprocessableEntity([
                    'message' => $message,
                    'errors' => ['start_date' => [$message]],
                ])];
            }

            return [null, null];
        }

        if ($period->status === PayrollPeriodStatus::Closed->value) {
            return [$period, $this->unprocessableEntity([
                'message' => 'This payroll period is already closed.',
                'errors' => ['start_date' => ['This payroll period is already closed.']],
            ])];
        }

        return [$period, null];
    }

    private function canManagePayroll(): bool
    {
        $user = Auth::user();

        return $user !== null
            && ($user->hasRoleName(RoleName::Admin->value) || $user->hasRoleName(RoleName::HRPersonnel->value));
    }
}
