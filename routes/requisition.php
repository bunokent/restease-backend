<?php

use App\Http\Controllers\Requisition\RequestController;

/**
 * ★─────── Plan Subscription Management System  ───────★
 */
Route::prefix('requisition/request')->group(function () {
    Route::get('/', [RequestController::class, 'index']);
    Route::get('/items/{itemId}/details', [RequestController::class, 'getItemDetails']);
    Route::get('/items', [RequestController::class, 'getItems']);

    Route::get('/get/{userId}', [RequestController::class, 'getRequests']);
    Route::get('/{requestId}', [RequestController::class, 'getRequest']);

    Route::post('/create', [RequestController::class, 'createRequest']);
    Route::post('/{requestId}/cancel', [RequestController::class, 'cancelRequest']);

    Route::post('/{requestId}/item', [RequestController::class, 'addRequestItem']);
    Route::post('/{requestId}/item/{requestItemId}/cancel', [RequestController::class, 'cancelRequestItem']);
    Route::put('/item/{requestItemId}', [RequestController::class, 'updateRequestItem']);
    Route::put('/update/{requestId}', [RequestController::class, 'update']);

    Route::get('/item/{requestItemId}/updates', [RequestController::class, 'getRequestItemUpdates']);
});
