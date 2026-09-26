<?php

use App\Http\Controllers\CaseManagement\FuneralCaseController;

Route::prefix('case')->group(function () {
    Route::get('/', [FuneralCaseController::class, 'index']);
    Route::get('/get/{caseId}', [FuneralCaseController::class, 'get']);
    Route::post('/store/new-client', [FuneralCaseController::class, 'storeWithNewClient']);
    Route::post('/store/{client}', [FuneralCaseController::class, 'store']);
    Route::post('/{funeralCase}/approve', [FuneralCaseController::class, 'approve']);
});
