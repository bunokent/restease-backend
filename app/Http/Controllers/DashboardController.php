<?php

namespace App\Http\Controllers;

use App\Models\CashDisbursementRequest;
use App\Models\FuneralCase;
use App\Models\Payslip;
use App\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;

class DashboardController extends ApiController
{
    /**
     * All funeral cases for the Case Volume Trend chart.
     * No pagination limit — returns every case with created_at for grouping.
     */
    public function caseTrend(): JsonResponse
    {
        $cases = FuneralCase::select('id', 'case_number', 'created_at')
            ->orderByDesc('created_at')
            ->get();

        return $this->ok(
            'Case trend data fetched successfully.',
            $cases
        );
    }

    /**
     * Financial distribution stats for the dashboard.
     * Returns totals for Disbursed, POs, and Payroll — no pagination limits.
     */
    public function financialStats(): JsonResponse
    {
        $disbursedTotal = (float) CashDisbursementRequest::where('status', 'completed')
            ->sum('actual_disbursed_amount');

        $poTotal = (float) PurchaseOrder::sum('total');

        $payrollTotal = (float) Payslip::sum('net_amount');

        return $this->ok(
            'Financial stats fetched successfully.',
            [
                'disbursed' => $disbursedTotal,
                'pos' => $poTotal,
                'payroll' => $payrollTotal,
            ]
        );
    }
}
