<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Concerns\FiltersByYearMonth;
use App\Http\Requests\Requisition\CreateCashReturnRequest;
use App\Models\CashDisbursementRequest;
use App\Models\CashReturn;
use App\Models\Employee;
use App\Support\Notifications\CashReturnNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cash returns — the unused cash handed back against a cash disbursement.
 *
 * The administrator sees every return; an employee only sees the returns they
 * made or the ones against their own disbursements.
 */
class CashReturnController extends ApiController
{
    use FiltersByYearMonth;

    public function index(Request $request): JsonResponse
    {
        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $search = trim((string) $request->query('search', ''));

        $query = CashReturn::with([
            'returnedBy',
            'receivedBy',
            'cashDisbursement' => fn ($disbursement) => $disbursement
                ->with('purchaseOrder', 'employee')
                ->withSum(
                    ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                    'amount'
                ),
        ]);

        $this->scopeVisible($query, $employee);

        if ($search !== '') {
            $like = strtolower($search).'%';
            $query->where(function (Builder $sub) use ($like) {
                $sub->whereRaw('LOWER(return_number) LIKE ?', [$like])
                    ->orWhereHas('cashDisbursement', fn (Builder $disbursement) => $disbursement
                        ->whereRaw('LOWER(request_number) LIKE ?', [$like]));
            });
        }

        $this->applyYearMonthFilter($query, $request, 'returned_at');

        $perPage = max(1, min((int) $request->query('per_page', 10), 100));
        $paginator = $query->latest('returned_at')->paginate($perPage)->withQueryString();

        // Stats over the visible scope, ignoring search.
        $statsQuery = CashReturn::query();
        $this->scopeVisible($statsQuery, $employee);

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'total_amount' => (float) (clone $statsQuery)->sum('amount'),
            'this_month' => (clone $statsQuery)
                ->whereBetween('returned_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ];

        return $this->ok('Cash returns retrieved successfully.', [
            ...$paginator->toArray(),
            'returns' => $paginator->items(),
            'stats' => $stats,
        ]);
    }

    public function store(CreateCashReturnRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid cash disbursement ID.');
        }

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $disbursement = CashDisbursementRequest::find($id);

        if (! $disbursement) {
            return $this->notFound('Cash disbursement not found.');
        }

        $data = $request->validated();
        $amount = round((float) $data['amount'], 2);

        try {
            $cashReturn = DB::transaction(function () use ($disbursement, $data, $amount, $employee) {
                // Re-read under a lock so two returns cannot both clear the same
                // balance. The amount already handed back but not yet received is
                // reserved, so the same cash cannot be returned twice.
                $locked = CashDisbursementRequest::whereKey($disbursement->id)
                    ->lockForUpdate()
                    ->first();

                $pending = round((float) $locked->cashReturns()
                    ->where('status', 'returned')
                    ->sum('amount'), 2);
                $available = round((float) $locked->balance - $pending, 2);

                if ($available <= 0) {
                    throw new CustomValidationException(
                        'amount',
                        'This disbursement has no balance left to return.'
                    );
                }

                if ($amount > $available) {
                    throw new CustomValidationException(
                        'amount',
                        'The amount may not exceed the remaining balance of ₱'.number_format($available, 2).'.'
                    );
                }

                // The cash is handed back here, but the balance is not reduced
                // until the administrator confirms receiving it.
                return CashReturn::create([
                    'cash_disbursement_request_id' => $locked->id,
                    'return_number' => $this->generateNumber(),
                    'amount' => $amount,
                    'returned_by' => $employee->id,
                    // Returned by the custodian; the admin marks it received later.
                    'status' => 'returned',
                    'returned_at' => now()->toDateString(),
                    // Nothing is received until the administrator confirms it.
                    'received_by' => null,
                    'received_at' => null,
                    'remarks' => $data['remarks'] ?? null,
                ]);
            });

            $cashReturn = $this->loadResource($cashReturn);

            // Alert the administrators that a return is awaiting receipt.
            app(CashReturnNotification::class)->notifyReturned($cashReturn);

            return $this->created('Cash return created successfully.', $cashReturn);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create cash return', [
                'cash_disbursement_request_id' => $id,
                'message' => $throwable->getMessage(),
            ]);

            return $this->internalServerError('Something went wrong while creating the cash return.');
        }
    }

    /**
     * Mark a cash return as received — the administrator's confirmation that
     * the cash was handed over. This is the moment the cash leaves the
     * disbursement balance; the receiver and received date are stamped.
     */
    public function receive(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid cash return ID.');
        }

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $cashReturn = CashReturn::find($id);

        if (! $cashReturn) {
            return $this->notFound('Cash return not found.');
        }

        if ($cashReturn->status === 'received') {
            return $this->badRequest('This cash return has already been received.');
        }

        try {
            DB::transaction(function () use ($cashReturn, $employee) {
                $amount = round((float) $cashReturn->amount, 2);

                // Lock the disbursement so a concurrent receipt cannot race the
                // balance down twice.
                $disbursement = CashDisbursementRequest::whereKey($cashReturn->cash_disbursement_request_id)
                    ->lockForUpdate()
                    ->first();

                // Confirming receipt is the moment the returned cash leaves the
                // balance. It never drops below zero.
                if ($disbursement) {
                    $disbursement->update([
                        'balance' => max(0, round((float) $disbursement->balance - $amount, 2)),
                    ]);
                }

                $cashReturn->update([
                    'status' => 'received',
                    // The administrator's record acts as the receiving signature.
                    'received_by' => $employee->id,
                    'received_at' => now()->toDateString(),
                ]);
            });

            $cashReturn = $this->loadResource($cashReturn->refresh());

            // Alert the property custodian that the return is settled.
            app(CashReturnNotification::class)->notifyReceived($cashReturn);

            return $this->ok('Cash return marked as received.', $cashReturn);
        } catch (Throwable $throwable) {
            Log::error('Failed to receive cash return', [
                'cash_return_id' => $id,
                'message' => $throwable->getMessage(),
            ]);

            return $this->internalServerError('Something went wrong while receiving the cash return.');
        }
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid cash return ID.');
        }

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $cashReturn = CashReturn::find($id);

        if (! $cashReturn) {
            return $this->notFound('Cash return not found.');
        }

        if (! $this->canView($cashReturn, $employee)) {
            return $this->forbidden('You are not allowed to view this cash return.');
        }

        return $this->ok(
            'Cash return retrieved successfully.',
            $this->loadResource($cashReturn)
        );
    }

    public function downloadForm(string $id): Response
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid cash return ID.');
        }

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $cashReturn = CashReturn::find($id);

        if (! $cashReturn) {
            return $this->notFound('Cash return not found.');
        }

        if (! $this->canView($cashReturn, $employee)) {
            return $this->forbidden('You are not allowed to download this cash return.');
        }

        $cashReturn = $this->loadResource($cashReturn);

        $pdf = Pdf::loadView('pdfs.cash-return', [
            'cashReturn' => $cashReturn,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$cashReturn->return_number}.pdf");
    }

    /**
     * Administrators see every return; everyone else sees the returns they made
     * or the ones against their own disbursements.
     */
    private function scopeVisible(Builder $query, Employee $employee): Builder
    {
        if (Auth::user()?->active_role === RoleName::Admin->value) {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($employee) {
            $sub->where('returned_by', $employee->id)
                ->orWhereHas('cashDisbursement', fn (Builder $disbursement) => $disbursement
                    ->where('employee_id', $employee->id));
        });
    }

    private function canView(CashReturn $cashReturn, Employee $employee): bool
    {
        if (Auth::user()?->active_role === RoleName::Admin->value) {
            return true;
        }

        if ($cashReturn->returned_by === $employee->id) {
            return true;
        }

        return $cashReturn->cashDisbursement?->employee_id === $employee->id;
    }

    private function loadResource(CashReturn $cashReturn): CashReturn
    {
        return $cashReturn->load([
            'returnedBy',
            'receivedBy',
            'cashDisbursement.purchaseOrder',
            'cashDisbursement.employee',
            'cashDisbursement.reviewedBy',
        ]);
    }

    private function generateNumber(): string
    {
        do {
            $number = 'CR-'.Str::upper(Str::random(8));
        } while (CashReturn::where('return_number', $number)->exists());

        return $number;
    }
}
