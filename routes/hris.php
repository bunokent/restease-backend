<?php

use App\Enums\RoleName;
use App\Http\Controllers\HRIS\CashAdvanceController;
use App\Http\Controllers\HRIS\EmployeeController;
use App\Http\Controllers\HRIS\EmployeeRoleController;
use App\Http\Controllers\HRIS\PayRateController;
use App\Http\Controllers\HRIS\PayrollController;
use App\Http\Controllers\HRIS\PayrollSettingController;
use App\Http\Controllers\HRIS\RoleController;

/**
 * ★─────── HRIS (HR Personnel & Admin) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::HRPersonnel->value.','.RoleName::Admin->value])->prefix('employees')->group(function () {
    Route::get('/roles', [EmployeeRoleController::class, 'index']);
    Route::get('/{id}/roles', [EmployeeRoleController::class, 'show']);
    Route::patch('/{id}/roles/edit', [EmployeeRoleController::class, 'update']);

    Route::get('/', [EmployeeController::class, 'index']);
    Route::get('/referral-options', [EmployeeController::class, 'referralOptions']);
    Route::get('/unverified-count', [EmployeeController::class, 'countUnverifiedActive']);
    Route::post('/create', [EmployeeController::class, 'create']);
    Route::get('/{id}', [EmployeeController::class, 'show']);
    Route::patch('/{id}/edit', [EmployeeController::class, 'update']);
});

/**
 * ★─────── PAY RATES (Task-based Payroll) ───────★
 *
 * Admin-owned: setting (and changing) the pay rates that payroll is priced
 * from is an administrative control, so HR personnel no longer handle it.
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::Admin->value])->prefix('pay-rates')->group(function () {
    Route::get('/', [PayRateController::class, 'index']);
    Route::post('/create', [PayRateController::class, 'create']);
    Route::patch('/{id}/edit', [PayRateController::class, 'update']);
});

/**
 * ★─────── PAYROLL SETTINGS (night-rate window) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::HRPersonnel->value.','.RoleName::Admin->value])->prefix('payroll-settings')->group(function () {
    Route::get('/', [PayrollSettingController::class, 'show']);
    Route::patch('/', [PayrollSettingController::class, 'update']);
});

/**
 * ★─────── CASH ADVANCES (HR) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::HRPersonnel->value.','.RoleName::Admin->value])->prefix('cash-advances')->group(function () {
    Route::get('/', [CashAdvanceController::class, 'index']);
    Route::get('/{id}', [CashAdvanceController::class, 'show']);
});

/**
 * ★─────── WEEKLY PAYROLL (Task-based Payroll) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::HRPersonnel->value.','.RoleName::Admin->value])->prefix('payrolls')->group(function () {
    Route::get('/', [PayrollController::class, 'index']);
    Route::get('/periods', [PayrollController::class, 'periods']);
    Route::get('/periods/{id}', [PayrollController::class, 'showPeriod']);
    Route::patch('/periods/{id}', [PayrollController::class, 'updatePeriod']);
    Route::patch('/periods/{id}/close', [PayrollController::class, 'closePeriod']);
    Route::post('/periods/{id}/finalize-all', [PayrollController::class, 'finalizeAll']);
    Route::post('/periods/{id}/request-disbursement', [PayrollController::class, 'requestDisbursement']);
    Route::post('/period/{id}', [PayrollController::class, 'sync']);
    Route::get('/history', [PayrollController::class, 'history']);
    Route::get('/{id}', [PayrollController::class, 'show']);
    Route::get('/{id}/payslip-pdf', [PayrollController::class, 'downloadPdf']);
    Route::post('/generate', [PayrollController::class, 'generate']);
    Route::patch('/{id}/deductions', [PayrollController::class, 'updateDeductions']);
    Route::patch('/{id}/finalize', [PayrollController::class, 'finalize']);
    Route::patch('/{id}/unfinalize', [PayrollController::class, 'unfinalize']);
    Route::patch('/{id}/mark-received', [PayrollController::class, 'markReceived']);
});

/**
 * ★─────── METADATA ROUTES ───────★
 */
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/meta/roles', [RoleController::class, 'index']);
    Route::get('/meta/role-permissions', [RoleController::class, 'showRoleWithPermissions']);
});
