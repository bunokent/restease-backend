<?php

use App\Http\Controllers\ResourceManagement\ChapelController;

Route::prefix('chapel')->group(function () {
    Route::post('/create', [ChapelController::class, 'createChapel']);
});
