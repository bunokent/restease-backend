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

    // Only the owning client may cancel a still-pending pre-order.
    Route::middleware([
        'auth:sanctum',
        'role:'.RoleName::Client->value,
    ])->group(function () {
        Route::post('/{id}/cancel', [PreRegistrationController::class, 'cancelPreOrder']);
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
