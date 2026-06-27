<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\HRController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/validate', [UserController::class, 'validateSetupLink']);
    Route::post('/forgot-password', [UserController::class, 'updatePassword']);
    Route::post('/setup', [UserController::class, 'updatePassword'])->name('user.setup');
    Route::post('/request-reset', [UserController::class, 'requestPasswordReset'])->name('user.forgot_password');
    Route::post('/login', [UserController::class, 'loginUser']);

    Route::post('/logout', [UserController::class, 'logoutUser'])->middleware('auth:sanctum');
    Route::get('/user', [UserController::class, 'getUser'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->prefix('employee')->group(function () {
    Route::post('/create', [HRController::class, 'createEmployee']);
});

Route::get('/meta/roles', [ApiController::class, 'getRoles']);

// Psyche
// Route::middleware('auth:sanctum')->prefix('plan')->group(function () {
//     Route::post('/service-package/create', [PlanController::class, 'createServicePackage']);
// });

Route::prefix('plan/service-package')->group(function () {
    Route::post('/create', [PlanController::class, 'createServicePackage']);
    Route::patch('/{id}/update', [PlanController::class, 'updateServicePackage']);
    Route::patch('/{id}/status/{status}', [PlanController::class, 'updateServicePackageStatus']);
    Route::patch('/inclusion/{id}/update', [PlanController::class, 'updateInclusion']);
    Route::post('/add-inclusion/{id}', [PlanController::class, 'addInclusion']);
});
