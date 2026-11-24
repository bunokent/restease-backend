<?php

use App\Enums\RoleName;
use App\Http\Controllers\CaseManagement\AdditionalExpenseController;
use App\Http\Controllers\CaseManagement\FuneralCaseController;
use App\Http\Controllers\CaseManagement\FuneralCaseEquipmentController;
use App\Http\Controllers\CaseManagement\IntermentAssignmentController;
use App\Http\Controllers\System\SystemSettingController;

Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value.','.RoleName::PropertyCustodian->value,
])->prefix('case')->group(function () {
    Route::get('/', [FuneralCaseController::class, 'index']);
    Route::get('/get/{caseId}', [FuneralCaseController::class, 'get']);
    Route::post('/store/new-client', [FuneralCaseController::class, 'storeWithNewClient']);
    Route::post('/store/{client}', [FuneralCaseController::class, 'store']);
    Route::post('/{funeralCase}/approve', [FuneralCaseController::class, 'approve']);

    // Extra charges raised on a case, tracked as paid or unpaid.
    Route::get('/{funeralCase}/additional-expenses', [AdditionalExpenseController::class, 'index']);
    Route::post('/{funeralCase}/additional-expenses', [AdditionalExpenseController::class, 'store']);
    Route::patch('/{funeralCase}/additional-expenses/{additionalExpense}', [AdditionalExpenseController::class, 'update'])->scopeBindings();
    Route::delete('/{funeralCase}/additional-expenses/{additionalExpense}', [AdditionalExpenseController::class, 'destroy'])->scopeBindings();
});

/*
 * Wake scheduling + equipment for a funeral case.
 *
 * Everyone who works the board (admin, frontdesk, property custodian) may
 * view it. Only the frontdesk and property custodian record equipment
 * movements — the admin's role is to view (and to review the damage/loss
 * report).
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value.','.RoleName::PropertyCustodian->value,
])->prefix('case')->group(function () {
    Route::get('/schedule-board', [FuneralCaseController::class, 'scheduleBoard']);
    Route::get('/{funeralCase}/equipment', [FuneralCaseEquipmentController::class, 'index']);
});

/*
 * Wake schedule history — completed cases with their completion photo.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value.','.RoleName::PropertyCustodian->value,
])->prefix('case')->group(function () {
    Route::get('/schedule-board/history', [FuneralCaseController::class, 'scheduleHistory']);
});

Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value.','.RoleName::PropertyCustodian->value,
])->prefix('case')->group(function () {
    Route::get('/equipment/fixed-items', [FuneralCaseEquipmentController::class, 'fixedItems']);
    Route::get('/equipment/deliverers', [FuneralCaseEquipmentController::class, 'deliverers']);
    Route::post('/{funeralCase}/equipment/dispatch', [FuneralCaseEquipmentController::class, 'dispatch']);
    Route::post('/{funeralCase}/equipment/return', [FuneralCaseEquipmentController::class, 'returnEquipment']);
    Route::get('/{funeralCase}/equipment/pending', [FuneralCaseEquipmentController::class, 'pendingRequests']);
    Route::post('/{funeralCase}/equipment/pending/review', [FuneralCaseEquipmentController::class, 'reviewPendingCaseRequests'])->scopeBindings();
    Route::get('/equipment/pending/all', [FuneralCaseEquipmentController::class, 'allPendingRequests']);
});

Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value,
])->prefix('case')->group(function () {
    Route::get('/equipment/damage-loss', [FuneralCaseEquipmentController::class, 'damageLoss']);
    Route::get('/equipment/dispatch-changes', [FuneralCaseEquipmentController::class, 'dispatchChanges']);

    // Editing case data from the wake schedule view is an admin-only action;
    // frontdesk and property custodian work the board view-only.
    Route::put('/{funeralCase}/deceased-profile', [FuneralCaseController::class, 'updateDeceasedProfile']);
    Route::put('/{funeralCase}/interment', [FuneralCaseController::class, 'updateInterment']);

    // Re-point a pending case at an in-stock casket when its linked casket
    // ran out of stock, so the case can be approved.
    Route::put('/{funeralCase}/casket', [FuneralCaseController::class, 'updateCasket']);
});

/*
 * Interment assignment — admin and frontdesk assign a driver and vehicle
 * to deliver the deceased to the interment place.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value,
])->prefix('case')->group(function () {
    Route::put('/{funeralCase}/interment-assignment', [IntermentAssignmentController::class, 'assign']);
    Route::get('/drivers', [IntermentAssignmentController::class, 'drivers']);
    Route::get('/vehicles', [IntermentAssignmentController::class, 'vehicles']);
});

/*
 * Driver-facing interment assignment workflow. Mirrors the rider transport
 * flow: assigned → picked_up → in_transit → completed (or failed).
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Driver->value,
])->prefix('driver')->group(function () {
    Route::get('/interment-assignments', [IntermentAssignmentController::class, 'driverIndex']);
    Route::post('/interment-assignments/{intermentAssignment}/pick-up', [IntermentAssignmentController::class, 'pickUp']);
    Route::post('/interment-assignments/{intermentAssignment}/start-transit', [IntermentAssignmentController::class, 'startTransit']);
    Route::post('/interment-assignments/{intermentAssignment}/complete', [IntermentAssignmentController::class, 'complete']);
    Route::post('/interment-assignments/{intermentAssignment}/fail', [IntermentAssignmentController::class, 'fail']);
    Route::post('/interment-assignments/{intermentAssignment}/refuse', [IntermentAssignmentController::class, 'refuse']);
    Route::post('/interment-assignments/{intermentAssignment}/reassign', [IntermentAssignmentController::class, 'reassign']);
});

/*
 * System settings — admin only.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value,
])->prefix('system-settings')->group(function () {
    Route::get('/{key}', [SystemSettingController::class, 'show']);
    Route::patch('/{key}', [SystemSettingController::class, 'update']);
});
