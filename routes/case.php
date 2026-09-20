<?php

use App\Http\Controllers\CaseManagement\FuneralCaseController;

Route::prefix('case')->group(function () {
    Route::get('/', [FuneralCaseController::class, 'index']);
    Route::get('/get/{caseId}', [FuneralCaseController::class, 'get']);
    Route::post('/store/{client}', [FuneralCaseController::class, 'store']);
});
