<?php

namespace App\Http\Controllers\HRIS;

use App\Http\Controllers\ApiController;
use App\Models\CashAdvanceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashAdvanceController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        $employee = $user?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $status = $request->query('status');
        $search = trim((string) $request->query('search', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(50, max(1, (int) $request->query('per_page', 10)));

        $query = CashAdvanceRequest::query()
            ->with(['employee', 'reviewedBy', 'formGeneratedBy', 'completedBy'])
            ->whereNotNull('payment_status')
            ->orderByDesc('updated_at');

        if (in_array($status, ['ongoing', 'paid'], true)) {
            $query->where('payment_status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('advance_number', 'like', '%'.$search.'%')
                    ->orWhereHas('employee', function ($eq) use ($search) {
                        $eq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('middle_name', 'like', '%'.$search.'%');
                    });
            });
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(function (CashAdvanceRequest $advance) {
            $emp = $advance->employee;

            return [
                'id' => $advance->id,
                'advance_number' => $advance->advance_number,
                'employee_id' => $advance->employee_id,
                'advance_amount' => (float) $advance->advance_amount,
                'actual_released_amount' => $advance->actual_released_amount !== null ? (float) $advance->actual_released_amount : null,
                'required_date' => $advance->required_date,
                'released_at' => $advance->released_at,
                'payment_method' => $advance->payment_method,
                'actual_payment_method' => $advance->actual_payment_method,
                'reference_number' => $advance->reference_number,
                'status' => $advance->status,
                'payment_status' => $advance->payment_status,
                'remarks' => $advance->remarks,
                'created_at' => $advance->created_at,
                'updated_at' => $advance->updated_at,
                'employee' => $emp ? [
                    'id' => $emp->id,
                    'first_name' => $emp->f_name ?? $emp->first_name ?? null,
                    'last_name' => $emp->l_name ?? $emp->last_name ?? null,
                    'middle_name' => $emp->m_name ?? $emp->middle_name ?? null,
                    'employee_id' => $emp->code ?? $emp->employee_id ?? null,
                ] : null,
            ];
        });

        $statsQuery = CashAdvanceRequest::query()->whereNotNull('payment_status');
        $stats = [
            'ongoing' => (clone $statsQuery)->where('payment_status', 'ongoing')->count(),
            'paid' => (clone $statsQuery)->where('payment_status', 'paid')->count(),
            'all' => (clone $statsQuery)->count(),
        ];

        return $this->ok('Cash advances retrieved successfully.', [
            'data' => $items,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
            'stats' => $stats,
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $advance = CashAdvanceRequest::with(['employee', 'payslips.employee', 'payslips.payrollPeriod'])
            ->find($id);

        if (! $advance) {
            return $this->notFound('Cash advance not found.');
        }

        $payslips = $advance->payslips->map(function ($payslip) {
            return [
                'id' => $payslip->id,
                'payslip_number' => $payslip->payslip_number,
                'status' => $payslip->status,
                'gross_amount' => (float) $payslip->gross_amount,
                'total_deductions' => (float) $payslip->total_deductions,
                'net_amount' => (float) $payslip->net_amount,
                'date_paid' => $payslip->date_paid,
                'amount_deducted' => $payslip->pivot ? (float) $payslip->pivot->amount : 0,
                'payroll_period' => $payslip->payrollPeriod ? [
                    'start_date' => $payslip->payrollPeriod->start_date,
                    'end_date' => $payslip->payrollPeriod->end_date,
                ] : null,
            ];
        });

        $totalDeducted = $payslips->sum('amount_deducted');

        return $this->ok('Cash advance retrieved successfully.', [
            'cash_advance' => [
                'id' => $advance->id,
                'advance_number' => $advance->advance_number,
                'employee_id' => $advance->employee_id,
                'advance_amount' => (float) $advance->advance_amount,
                'actual_released_amount' => $advance->actual_released_amount !== null ? (float) $advance->actual_released_amount : null,
                'required_date' => $advance->required_date,
                'released_at' => $advance->released_at,
                'payment_method' => $advance->payment_method,
                'actual_payment_method' => $advance->actual_payment_method,
                'reference_number' => $advance->reference_number,
                'status' => $advance->status,
                'payment_status' => $advance->payment_status,
                'remarks' => $advance->remarks,
                'created_at' => $advance->created_at,
                'updated_at' => $advance->updated_at,
                'employee' => $advance->employee ? [
                    'id' => $advance->employee->id,
                    'first_name' => $advance->employee->f_name ?? $advance->employee->first_name ?? null,
                    'last_name' => $advance->employee->l_name ?? $advance->employee->last_name ?? null,
                    'middle_name' => $advance->employee->m_name ?? $advance->employee->middle_name ?? null,
                    'employee_id' => $advance->employee->code ?? $advance->employee->employee_id ?? null,
                ] : null,
            ],
            'payslips' => $payslips,
            'summary' => [
                'total_deducted' => round($totalDeducted, 2),
                'balance' => round(max(0, (float) ($advance->actual_released_amount ?? $advance->advance_amount) - $totalDeducted), 2),
            ],
        ]);
    }
}
