<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployeeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'loginUser']);
    Route::post('/logout', [AuthController::class, 'logoutUser'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->prefix('employee')->group(function () {
    Route::post('/create', [EmployeeController::class, 'createEmployee']);
});
