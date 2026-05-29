<?php

use App\Http\Controllers\HRController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('user')->group(function () {
    Route::get('/setup', [UserController::class, 'validateSetupLink'])->name('user.setup');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/', function (Request $request) {
            return $request->user();
        });

    });

});

Route::prefix('auth')->group(function () {
    Route::post('/login', [UserController::class, 'loginUser']);
    Route::post('/logout', [UserController::class, 'logoutUser'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->prefix('employee')->group(function () {
    Route::post('/create', [HRController::class, 'createEmployee']);
});
