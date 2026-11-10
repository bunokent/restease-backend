<?php

use App\Enums\RoleName;
use App\Http\Controllers\CaseManagement\BodyRetrievalController;
use App\Http\Controllers\CaseManagement\EmbalmerDeceasedProfileController;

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
    Route::get('/embalmers', [BodyRetrievalController::class, 'embalmers']);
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

/*
 * Deceased profiles for embalmer assignment — admin and frontdesk can
 * list all deceased profiles and assign/re-assign an embalmer to each.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value,
])->group(function () {
    Route::get('/deceased-profiles', [BodyRetrievalController::class, 'deceasedProfilesForAssignment']);
    Route::patch('/deceased-profiles/{id}/embalmer', [BodyRetrievalController::class, 'assignEmbalmer']);
});

/*
 * Embalmer-facing view of deceased profiles assigned to them.
 */
Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Embalmer->value,
])->prefix('embalmer')->group(function () {
    Route::get('/deceased-profiles', [EmbalmerDeceasedProfileController::class, 'index']);
    Route::patch('/deceased-profiles/{id}/complete', [EmbalmerDeceasedProfileController::class, 'complete']);
});
