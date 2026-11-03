<?php

use App\Http\Controllers\AuthController;

/**
 * ★─────── Authentication ───────★
 */
Route::prefix('auth')->group(function () {
    Route::get('/validate', [AuthController::class, 'validateToken']);
    Route::post('/forgot-password', [AuthController::class, 'requestPasswordReset']);
    Route::patch('/update-password', [AuthController::class, 'updatePassword']);

    Route::post('/login', [AuthController::class, 'loginUser']);

    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/logout', [AuthController::class, 'logoutUser'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'getUser'])->middleware('auth:sanctum');
    Route::post('/switch-role', [AuthController::class, 'switchRole'])->middleware('auth:sanctum');
    Route::get('/user-roles', [AuthController::class, 'getUserRoles'])->middleware('auth:sanctum');

    Route::patch('/change-password', [AuthController::class, 'changePassword'])
        ->middleware(['auth:sanctum', 'throttle:10,1']);
});
