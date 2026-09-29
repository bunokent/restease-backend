<?php

use App\Http\Controllers\Transport\TransportController;

Route::prefix('transports')->group(function () {
    Route::get('/dispatch-board', [TransportController::class, 'dispatchBoard']);
    Route::post('/dispatch/{requestId}', [TransportController::class, 'dispatch']);
    Route::post('/{id}/confirm-receipt', [TransportController::class, 'confirmReceipt']);
    Route::get('riders', [TransportController::class, 'riders']);

});

Route::prefix('rider')->group(function () {
    Route::get('/my-trips', [TransportController::class, 'myTrips']);
    Route::post('/{id}/pick-up', [TransportController::class, 'pickUp']);
    Route::post('/{id}/start-transit', [TransportController::class, 'startTransit']);
    Route::post('/{id}/hand-over', [TransportController::class, 'handOver']);
    Route::post('/{id}/fail', [TransportController::class, 'reportFailure']);
});
