<?php

use App\Http\Controllers\ManufacturingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Manufacturing Routes (All-in-One)
|--------------------------------------------------------------------------
*/
Route::get('/ping', function () {
    return 'pong';
});



Route::prefix('manufacturing')->group(function () {
    // =============================================
    // 1. CASKET CATALOG
    // =============================================
    Route::get('/caskets', [ManufacturingController::class, 'index']);
    Route::get('/caskets/options', [ManufacturingController::class, 'options']);
    Route::post('/caskets', [ManufacturingController::class, 'store']);
    Route::get('/caskets/{casket}', [ManufacturingController::class, 'show']);
    Route::put('/caskets/{casket}', [ManufacturingController::class, 'update']);
    Route::delete('/caskets/{casket}', [ManufacturingController::class, 'destroy']);

    // Production
    Route::post('/caskets/{casket}/request-production', [ManufacturingController::class, 'requestProduction']);
    Route::get('/caskets/{casket}/production-history', [ManufacturingController::class, 'productionHistory']);

    // =============================================
    // 2. JOB ORDERS
    // =============================================
    Route::get('/job-orders', [ManufacturingController::class, 'indexJobOrders']);
    Route::post('/job-orders', [ManufacturingController::class, 'storeJobOrder']);
    Route::get('/job-orders/{casketRequest}', [ManufacturingController::class, 'showJobOrder']);
    Route::put('/job-orders/{casketRequest}', [ManufacturingController::class, 'updateJobOrder']);
    Route::delete('/job-orders/{casketRequest}', [ManufacturingController::class, 'destroyJobOrder']);

    // Carpenter builds (flexible)
    Route::post('/carpenter/build', [ManufacturingController::class, 'carpenterBuild']);

    // =============================================
    // 3. DASHBOARDS
    // =============================================
    Route::get('/dashboard/carpenter', [ManufacturingController::class, 'carpenterDashboard']);
    Route::get('/dashboard/painter', [ManufacturingController::class, 'painterDashboard']);
    Route::get('/dashboard/designer', [ManufacturingController::class, 'designerDashboard']);

    // =============================================
    // 4. STATUS UPDATES
    // =============================================
    Route::patch('/job-orders/{casketRequest}/carpent', [ManufacturingController::class, 'carpent']);
    Route::patch('/job-orders/{casketRequest}/paint', [ManufacturingController::class, 'paint']);
    Route::patch('/job-orders/{casketRequest}/design', [ManufacturingController::class, 'design']);

    // =============================================
    // 5. WORKER HISTORY
    // =============================================
    Route::get('/history/carpenter', [ManufacturingController::class, 'carpenterHistory']);
    Route::get('/history/painter', [ManufacturingController::class, 'painterHistory']);
    Route::get('/history/designer', [ManufacturingController::class, 'designerHistory']);
});