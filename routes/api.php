<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\HRController;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::get('/validate', [AuthController::class, 'validateSetupLink']);
    Route::post('/setup', [AuthController::class, 'updatePassword'])->name('user.setup');
    Route::post('/forgot-password', [AuthController::class, 'requestPasswordReset'])->name('user.forgot_password');
    Route::patch('/forgot-password', [AuthController::class, 'updatePassword']);

    Route::post('/login', [AuthController::class, 'loginUser']);

    Route::post('/logout', [AuthController::class, 'logoutUser'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'getUser'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->prefix('employees')->group(function () {
    Route::get('/', [HRController::class, 'getEmployees']);
    Route::get('/{id}', [HRController::class, 'getEmployee']);
    Route::post('/create', [HRController::class, 'createEmployee']);
});

Route::get('/meta/roles', [ApiController::class, 'getRoles']);
Route::get('/meta/role-permissions', [HRController::class, 'getRolePermissions']);
