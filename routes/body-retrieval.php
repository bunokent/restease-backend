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
    Route::get('/check-duplicate', [BodyRetrievalController::class, 'checkDuplicate']);

    Route::post('/', [BodyRetrievalController::class, 'store']);

    Route::get('/{id}', [BodyRetrievalController::class, 'show']);
    Route::get('/{id}/certificate', [BodyRetrievalController::class, 'downloadCertificate']);
    Route::post('/{id}/certificate', [BodyRetrievalController::class, 'uploadCertificate']);
    Route::patch('/{id}/certificate', [BodyRetrievalController::class, 'markCertificateReceived']);
    Route::patch('/{id}/link-client', [BodyRetrievalController::class, 'linkClient']);
});
