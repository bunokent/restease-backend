<?php

use App\Enums\RoleName;
use App\Http\Controllers\Requisition\CashAdvanceRequestController;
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
    Route::get('/job-orders/{userId}', [ItemRequestController::class, 'getJobOrders']);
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
 * Workflow: pending -> awaiting_disbursement -> form_generated
 *         -> awaiting_signed_form -> completed
 * The requester owns creation/cancellation and resubmitting returned requests.
 * The admin owns processing: approve, reject, return, record the release,
 * hand the generated form over for signature, and complete the transaction.
 */
Route::middleware('auth:sanctum')->prefix('cash-disbursement-request')->group(function () {
    Route::get('/', [CashDisbursementRequestController::class, 'index']);
    Route::post('/create', [CashDisbursementRequestController::class, 'store']);
    Route::get('/{id}', [CashDisbursementRequestController::class, 'show']);
    Route::get('/{id}/form', [CashDisbursementRequestController::class, 'downloadForm']);
    Route::patch('/{id}/update', [CashDisbursementRequestController::class, 'update']);
    Route::patch('/{id}/cancel', [CashDisbursementRequestController::class, 'cancel']);
    Route::patch('/{id}/resubmit', [CashDisbursementRequestController::class, 'resubmit']);

    Route::middleware('role:'.RoleName::Admin->value)->group(function () {
        Route::patch('/{id}/approve', [CashDisbursementRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [CashDisbursementRequestController::class, 'reject']);
        Route::patch('/{id}/return', [CashDisbursementRequestController::class, 'returnForCorrection']);
        Route::patch('/{id}/disburse', [CashDisbursementRequestController::class, 'release']);
        Route::patch('/{id}/await-signature', [CashDisbursementRequestController::class, 'awaitSignature']);
        Route::patch('/{id}/complete', [CashDisbursementRequestController::class, 'complete']);
    });
});

/**
 * ★─────── Cash Reimbursement Request Management System  ───────★
 *
 * Workflow: pending -> awaiting_payment -> form_generated
 *         -> awaiting_signed_form -> completed
 * The requester owns creation/cancellation and resubmitting returned requests.
 * The admin owns processing: approve, reject, return, record the payment,
 * hand the generated form over for signature, and complete the transaction.
 */
Route::middleware('auth:sanctum')->prefix('cash-reimbursement-request')->group(function () {
    Route::get('/', [CashReimbursementRequestController::class, 'index']);
    Route::post('/create', [CashReimbursementRequestController::class, 'store']);
    Route::get('/{id}', [CashReimbursementRequestController::class, 'show']);
    Route::get('/{id}/form', [CashReimbursementRequestController::class, 'downloadForm']);
    Route::patch('/{id}/update', [CashReimbursementRequestController::class, 'update']);
    Route::patch('/{id}/cancel', [CashReimbursementRequestController::class, 'cancel']);
    Route::patch('/{id}/resubmit', [CashReimbursementRequestController::class, 'resubmit']);

    Route::middleware('role:'.RoleName::Admin->value)->group(function () {
        Route::patch('/{id}/approve', [CashReimbursementRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [CashReimbursementRequestController::class, 'reject']);
        Route::patch('/{id}/return', [CashReimbursementRequestController::class, 'returnForCorrection']);
        Route::patch('/{id}/pay', [CashReimbursementRequestController::class, 'release']);
        Route::patch('/{id}/await-signature', [CashReimbursementRequestController::class, 'awaitSignature']);
        Route::patch('/{id}/complete', [CashReimbursementRequestController::class, 'complete']);
    });
});

/**
 * ★─────── Cash Advance Request Management System  ───────★
 *
 * Workflow: pending -> awaiting_release -> form_generated
 *         -> awaiting_signed_form -> completed
 * The requester owns creation/cancellation and resubmitting returned requests.
 * The admin and HR personnel own processing: approve, reject, return, record
 * the release, hand the generated form over for signature, and complete it.
 */
Route::middleware('auth:sanctum')->prefix('cash-advance-request')->group(function () {
    Route::get('/', [CashAdvanceRequestController::class, 'index']);
    Route::post('/create', [CashAdvanceRequestController::class, 'store']);
    Route::get('/{id}', [CashAdvanceRequestController::class, 'show']);
    Route::get('/{id}/form', [CashAdvanceRequestController::class, 'downloadForm']);
    Route::patch('/{id}/update', [CashAdvanceRequestController::class, 'update']);
    Route::patch('/{id}/cancel', [CashAdvanceRequestController::class, 'cancel']);
    Route::patch('/{id}/resubmit', [CashAdvanceRequestController::class, 'resubmit']);

    Route::middleware(['role:'.RoleName::Admin->value.','.RoleName::HRPersonnel->value])->group(function () {
        Route::patch('/{id}/approve', [CashAdvanceRequestController::class, 'approve']);
        Route::patch('/{id}/reject', [CashAdvanceRequestController::class, 'reject']);
        Route::patch('/{id}/return', [CashAdvanceRequestController::class, 'returnForCorrection']);
        Route::patch('/{id}/release', [CashAdvanceRequestController::class, 'release']);
        Route::patch('/{id}/await-signature', [CashAdvanceRequestController::class, 'awaitSignature']);
        Route::patch('/{id}/complete', [CashAdvanceRequestController::class, 'complete']);
    });
});
