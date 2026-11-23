<?php

use App\Enums\RoleName;
use App\Http\Controllers\PlanManagement\PreRegistrationController;

Route::prefix('pre-registrations')->group(function () {
    // Public visitor submission.
    Route::post('/', [PreRegistrationController::class, 'store']);

    // Authenticated client submissions (static paths before /{id}).
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/mine', [PreRegistrationController::class, 'mine']);
        Route::post('/pre-order', [PreRegistrationController::class, 'preOrder']);
    });

    // Admin/frontdesk review.
    Route::middleware([
        'auth:sanctum',
        'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value,
    ])->group(function () {
        Route::get('/', [PreRegistrationController::class, 'index']);
        Route::get('/{id}', [PreRegistrationController::class, 'show']);
        Route::post('/{id}/approve', [PreRegistrationController::class, 'approve']);
        Route::post('/{id}/reject', [PreRegistrationController::class, 'reject']);
    });
});
