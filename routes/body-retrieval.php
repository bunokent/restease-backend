<?php

use App\Enums\RoleName;
use App\Http\Controllers\CaseManagement\BodyRetrievalController;

/**
 * ★─────── Body Retrieval Recording (Admin & Front Desk) ───────★
 *
 * Records the arrival of a deceased person and their deceased profile.
 * Deliberately separate from official case transaction creation.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value,
])->prefix('body-retrieval')->group(function () {
    Route::get('/', [BodyRetrievalController::class, 'index']);
    Route::get('/drivers', [BodyRetrievalController::class, 'drivers']);
    Route::get('/available-profiles', [BodyRetrievalController::class, 'availableProfiles']);
    Route::get('/check-duplicate', [BodyRetrievalController::class, 'checkDuplicate']);
    Route::get('/available', [BodyRetrievalController::class, 'available']);

    Route::post('/', [BodyRetrievalController::class, 'store']);

    Route::get('/{id}', [BodyRetrievalController::class, 'show']);
    Route::patch('/{id}', [BodyRetrievalController::class, 'update']);
    Route::get('/{id}/certificate', [BodyRetrievalController::class, 'downloadCertificate']);
    Route::patch('/{id}/certificate', [BodyRetrievalController::class, 'markCertificateReceived']);
    Route::post('/{id}/certificate', [BodyRetrievalController::class, 'uploadCertificate']);
});
