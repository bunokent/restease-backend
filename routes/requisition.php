<?php

use App\Enums\RoleName;
use App\Http\Controllers\Requisition\CashDisbursementRequestController;
use App\Http\Controllers\Requisition\CashReimbursementRequestController;
use App\Http\Controllers\Requisition\ItemRequestController;
use App\Http\Controllers\Requisition\JobRequestController;

/**
 * ★─────── Item Request Management System  ───────★
 */
Route::prefix('item-request')->group(function () {
    Route::get('/', [ItemRequestController::class, 'index']);
    Route::get('/item-details/{itemId}', [ItemRequestController::class, 'getItemDetails']);

    Route::get('/user/{userId}', [ItemRequestController::class, 'getRequests']);
    Route::get('/{requestId}', [ItemRequestController::class, 'getRequest']);

    Route::post('/create', [ItemRequestController::class, 'createRequest']);
    Route::post('/cancel/{requestId}', [ItemRequestController::class, 'cancelRequest']);

    // Per Item Edit, Add and Cancel
    Route::put('/update/{requestItemId}', [ItemRequestController::class, 'updateRequestItem']);
    Route::post('/add/{requestId}', [ItemRequestController::class, 'addRequestItem']);
    Route::post('/cancel/{requestId}/item/{requestItemId}', [ItemRequestController::class, 'cancelRequestItem']);
});

/**
 * ★─────── Job Request Management System  ───────★
 *
 * Workflow: pending -> approved | disapproved -> completed
 * The requester owns creation, editing and cancellation; processing
 * (approval, disapproval and fulfillment) is restricted to the admin role.
 */
Route::prefix('job-request')->group(function () {
    Route::get('/types', [JobRequestController::class, 'getJobTypes']);
    Route::get('/{userId}', [JobRequestController::class, 'index']);

    Route::post('/create', [JobRequestController::class, 'create']);
    Route::patch('/cancel/{id}', [JobRequestController::class, 'cancel']);

    Route::put('/update/{id}', [JobRequestController::class, 'update']);

    Route::middleware(['auth:sanctum', 'role:'.RoleName::Admin->value])->group(function () {
        Route::get('/', [JobRequestController::class, 'all']);
        // Scoped under /details so it never collides with the
        // employee-facing GET /{userId} route registered above.
        Route::get('/details/{id}', [JobRequestController::class, 'show']);
        Route::patch('/{id}/approve', [JobRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [JobRequestController::class, 'reject']);
        Route::patch('/{id}/verify', [JobRequestController::class, 'verify']);
        Route::patch('/{id}/return', [JobRequestController::class, 'returnForCorrection']);
    });
});

/**
 * ★─────── Cash Disbursement Request Management System  ───────★
 *
 * Workflow: pending -> approved | rejected -> disbursed
 * The requester owns creation/cancellation; processing (approval, rejection
 * and the actual fund release) is restricted to the admin role.
 */
Route::middleware('auth:sanctum')->prefix('cash-disbursement-request')->group(function () {
    Route::get('/', [CashDisbursementRequestController::class, 'index']);
    Route::post('/create', [CashDisbursementRequestController::class, 'store']);
    Route::get('/{id}', [CashDisbursementRequestController::class, 'show']);
    Route::patch('/{id}/update', [CashDisbursementRequestController::class, 'update']);
    Route::patch('/{id}/cancel', [CashDisbursementRequestController::class, 'cancel']);

    Route::middleware('role:'.RoleName::Admin->value)->group(function () {
        Route::patch('/{id}/approve', [CashDisbursementRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [CashDisbursementRequestController::class, 'reject']);
        Route::patch('/{id}/disburse', [CashDisbursementRequestController::class, 'release']);
    });
});

/**
 * ★─────── Cash Reimbursement Request Management System  ───────★
 *
 * Workflow: pending -> approved | rejected -> paid
 * Processing (approval, rejection and payment) is restricted to the admin role.
 */
Route::middleware('auth:sanctum')->prefix('cash-reimbursement-request')->group(function () {
    Route::get('/', [CashReimbursementRequestController::class, 'index']);
    Route::post('/create', [CashReimbursementRequestController::class, 'store']);
    Route::get('/{id}', [CashReimbursementRequestController::class, 'show']);
    Route::patch('/{id}/update', [CashReimbursementRequestController::class, 'update']);
    Route::patch('/{id}/cancel', [CashReimbursementRequestController::class, 'cancel']);

    Route::middleware('role:'.RoleName::Admin->value)->group(function () {
        Route::patch('/{id}/approve', [CashReimbursementRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [CashReimbursementRequestController::class, 'reject']);
        Route::patch('/{id}/pay', [CashReimbursementRequestController::class, 'release']);
    });
});
