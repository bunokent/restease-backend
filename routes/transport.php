<?php

use App\Http\Controllers\Transport\TransportController;

Route::prefix('transports')->group(function () {
    Route::get('/', [TransportController::class, 'index']);
    Route::get('/dispatch-board', [TransportController::class, 'dispatchBoard']);
    Route::post('/dispatch/{requestId}', [TransportController::class, 'dispatch']);
    Route::get('riders', [TransportController::class, 'riders']);
    Route::get('/{id}/receipt', [TransportController::class, 'downloadReceipt']);
    Route::get('/{id}/proof-of-delivery', [TransportController::class, 'downloadProofOfDelivery']);
    Route::get('/{id}/acknowledgement-receipt', [TransportController::class, 'downloadAcknowledgementReceipt']);
    Route::post('/{id}/acknowledgement-receipt', [TransportController::class, 'uploadAcknowledgementReceipt']);
    Route::get('/{id}', [TransportController::class, 'show']);

});

Route::prefix('rider')->group(function () {
    Route::get('/my-trips', [TransportController::class, 'myTrips']);
    Route::post('/{id}/pick-up', [TransportController::class, 'pickUp']);
    Route::post('/{id}/start-transit', [TransportController::class, 'startTransit']);
    Route::post('/{id}/hand-over', [TransportController::class, 'handOver']);
    Route::post('/{id}/fail', [TransportController::class, 'reportFailure']);
});
