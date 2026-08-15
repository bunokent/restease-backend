<?php

use App\Http\Controllers\Requisition\ItemRequestController;
use App\Http\Controllers\Requisition\JobRequestController;

/**
 * ★─────── Item Request Management System  ───────★
 */
Route::prefix('requisition/request')->group(function () {
    Route::get('/', [ItemRequestController::class, 'index']);
    Route::get('/items/{itemId}/details', [ItemRequestController::class, 'getItemDetails']);
    Route::get('/items', [ItemRequestController::class, 'getItems']);

    Route::get('/get/{userId}', [ItemRequestController::class, 'getRequests']);
    Route::get('/{requestId}', [ItemRequestController::class, 'getRequest']);

    Route::post('/create', [ItemRequestController::class, 'createRequest']);
    Route::post('/{requestId}/cancel', [ItemRequestController::class, 'cancelRequest']);

    Route::post('/{requestId}/item', [ItemRequestController::class, 'addRequestItem']);
    Route::post('/{requestId}/item/{requestItemId}/cancel', [ItemRequestController::class, 'cancelRequestItem']);
    Route::put('/item/{requestItemId}', [ItemRequestController::class, 'updateRequestItem']);
    Route::put('/update/{requestId}', [ItemRequestController::class, 'update']);

    Route::get('/item/{requestItemId}/updates', [ItemRequestController::class, 'getRequestItemUpdates']);
});

/**
 * ★─────── Job Request Management System  ───────★
 */
Route::prefix('request/job')->group(function () {
    Route::get('/', [JobRequestController::class, 'index']);
    Route::get('/types', [JobRequestController::class, 'getJobTypes']);
    Route::get('/show/{id}', [JobRequestController::class, 'show']);

    Route::post('/create', [JobRequestController::class, 'create']);
    Route::post('/cancel/{id}', [JobRequestController::class, 'cancel']);
    Route::put('/update/{id}', [JobRequestController::class, 'update']);
});
