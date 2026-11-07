<?php

use App\Http\Controllers\PlanManagement\ReviewController;
use Illuminate\Support\Facades\Route;

/* Public read for landing-page testimonials (guests included). */
Route::prefix('reviews')->group(function () {
    Route::get('/public', [ReviewController::class, 'index']);
});

Route::middleware('auth:sanctum')->prefix('reviews')->group(function () {
    Route::get('/', [ReviewController::class, 'index']);
    Route::get('/me', [ReviewController::class, 'showMine']);
    Route::get('/{id}', [ReviewController::class, 'show']);
    Route::post('/create', [ReviewController::class, 'store']);
    Route::patch('/{id}/update', [ReviewController::class, 'update']);
    Route::delete('/{id}', [ReviewController::class, 'destroy']);
});
