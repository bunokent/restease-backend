<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\HRController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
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
