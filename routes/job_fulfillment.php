<?php

use App\Enums\RoleName;
use App\Http\Controllers\Requisition\JobFulfillmentController;

/**
 * ★─────── Job Fulfillment Record Management  ───────★
 *
 * The admin creates and edits the fulfillment record for an approved job
 * request. The responsible employee uploads completion proof, which moves the
 * job request to pending_verification for admin review.
 */
Route::middleware('auth:sanctum')->prefix('job-fulfillments')->group(function () {
    Route::get('/', [JobFulfillmentController::class, 'index']);
    Route::get('/{id}', [JobFulfillmentController::class, 'show']);
    Route::get('/{id}/pdf', [JobFulfillmentController::class, 'downloadPdf']);
    Route::post('/{id}/proofs', [JobFulfillmentController::class, 'submitProof']);
    Route::delete('/proofs/{proofId}', [JobFulfillmentController::class, 'destroyProof']);

    Route::middleware('role:'.RoleName::Admin->value)->group(function () {
        Route::post('/create', [JobFulfillmentController::class, 'store']);
        Route::patch('/{id}/update', [JobFulfillmentController::class, 'update']);
    });
});
