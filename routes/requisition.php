<?php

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
 */
Route::prefix('job-request')->group(function () {
    Route::get('/types', [JobRequestController::class, 'getJobTypes']);
    Route::get('/{userId}', [JobRequestController::class, 'index']);

    Route::post('/create', [JobRequestController::class, 'create']);
    Route::patch('/cancel/{id}', [JobRequestController::class, 'cancel']);

    Route::put('/update/{id}', [JobRequestController::class, 'update']);
});
