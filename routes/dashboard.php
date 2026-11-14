<?php

use App\Http\Controllers\DashboardController;

Route::middleware(['auth:sanctum'])->prefix('dashboard')->group(function () {
    Route::get('/case-trend', [DashboardController::class, 'caseTrend']);
    Route::get('/financial-stats', [DashboardController::class, 'financialStats']);
});
