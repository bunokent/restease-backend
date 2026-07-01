<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HRController;
use App\Http\Controllers\PlanController;
use Illuminate\Support\Facades\Route;

/**
 * ============================================
 *
 * CREED ROUTES
 *
 * ============================================
 */

/**
 * ★─────── Authentication ───────★
 */
Route::prefix('auth')->group(function () {
    Route::get('/validate', [AuthController::class, 'validateLink']);
    Route::post('/setup', [AuthController::class, 'updatePassword'])->name('user.setup');
    Route::post('/forgot-password', [AuthController::class, 'requestPasswordReset'])->name('user.forgot_password');
    Route::patch('/forgot-password', [AuthController::class, 'updatePassword']);

    Route::post('/login', [AuthController::class, 'loginUser']);

    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/logout', [AuthController::class, 'logoutUser'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'getUser'])->middleware('auth:sanctum');
});

/**
 * ★─────── HRIS ───────★
 */
Route::middleware('auth:sanctum')->prefix('employees')->group(function () {
    Route::get('/', [HRController::class, 'getEmployees']);
    Route::get('/{id}', [HRController::class, 'getEmployee']);
    Route::post('/create', [HRController::class, 'createEmployee']);
});

/**
 * ★─────── METADATA ROUTES ───────★
 */
Route::get('/meta/roles', [ApiController::class, 'getRoles']);
Route::get('/meta/role-permissions', [HRController::class, 'getRolePermissions']);

/**
 * ============================================
 *
 * END OF CREED ROUTES
 *
 * ============================================
 */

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

Route::prefix('plan/client')->group(function () {
    Route::get('/s', [PlanController::class, 'getClients']);
    Route::get('/{id}', [PlanController::class, 'getClient']);
    Route::post('/create', [PlanController::class, 'createClient']);
    Route::patch('/{id}/update', [PlanController::class, 'updateClient']);
});
