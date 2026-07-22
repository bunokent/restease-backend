<?php

use App\Http\Controllers\ManufacturingController;

/*
|--------------------------------------------------------------------------
| Manufacturing & Production Routes
|--------------------------------------------------------------------------
*/
Route::prefix('manufacturing')->group(function () {
    // Casket Catalog
    Route::get('/caskets', [ManufacturingController::class, 'index']);
    Route::get('/caskets/options', [ManufacturingController::class, 'options']);
    Route::post('/caskets', [ManufacturingController::class, 'store']);
    Route::get('/caskets/{casket}', [ManufacturingController::class, 'show']);
    Route::put('/caskets/{casket}', [ManufacturingController::class, 'update']);
    Route::delete('/caskets/{casket}', [ManufacturingController::class, 'destroy']);

    // Job Orders
    Route::get('/job-orders', [ManufacturingController::class, 'indexJobOrders']);
    Route::post('/job-orders', [ManufacturingController::class, 'storeJobOrder']);
    Route::get('/job-orders/{casketRequest}', [ManufacturingController::class, 'showJobOrder']);
    Route::put('/job-orders/{casketRequest}', [ManufacturingController::class, 'updateJobOrder']);
    Route::delete('/job-orders/{casketRequest}', [ManufacturingController::class, 'destroyJobOrder']);
});
