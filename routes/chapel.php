<?php

use App\Http\Controllers\ResourceManagement\ChapelController;

Route::prefix('chapel')->group(function () {
    Route::post('/create', [ChapelController::class, 'createChapel']);
    Route::get('/available', [ChapelController::class, 'getAvailableChapels']);
    Route::get('{id}/schedules', [ChapelController::class, 'getChapelSchedules']);
    Route::get('{id}', [ChapelController::class, 'getChapelById']);
    Route::get('/', [ChapelController::class, 'getAllChapels']);
    Route::put('{id}', [ChapelController::class, 'updateChapel']);
    Route::patch('{id}/status', [ChapelController::class, 'updateChapelStatus']);

});
