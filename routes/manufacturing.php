<?php

use App\Http\Controllers\Manufacturing\CasketController;
use App\Http\Controllers\Manufacturing\DashboardController;
use App\Http\Controllers\Manufacturing\JobOrderController;
use App\Http\Controllers\Manufacturing\WorkerActionController;
use Illuminate\Support\Facades\Route;

Route::prefix('manufacturing')->group(function () {
    // =============================================
    // 1. CASKET CATALOG (CasketController)
    // =============================================
    Route::get('/caskets', [CasketController::class, 'index']);
    Route::get('/caskets/options', [CasketController::class, 'options']);
    Route::post('/caskets', [CasketController::class, 'store']);
    Route::get('/caskets/{casket}', [CasketController::class, 'show']);
    Route::put('/caskets/{casket}', [CasketController::class, 'update']);
    Route::delete('/caskets/{casket}', [CasketController::class, 'destroy']);
    Route::get('/caskets/{casket}/production-history', [CasketController::class, 'productionHistory']);

    // =============================================
    // 2. JOB ORDERS (JobOrderController)
    // =============================================
    // Production request triggers job order creation
    Route::post('/caskets/{casket}/request-production', [JobOrderController::class, 'requestProduction']);
    Route::get('/caskets/{casket}/active-rates', [JobOrderController::class, 'activeRates']);

    Route::get('/job-orders', [JobOrderController::class, 'indexJobOrders']);
    Route::post('/job-orders', [JobOrderController::class, 'storeJobOrder']);
    Route::get('/job-orders/{casketRequest}', [JobOrderController::class, 'showJobOrder']);
    Route::put('/job-orders/{casketRequest}', [JobOrderController::class, 'updateJobOrder']);
    Route::delete('/job-orders/{casketRequest}', [JobOrderController::class, 'destroyJobOrder']);
    Route::post('/job-orders/bulk-delete', [JobOrderController::class, 'bulkDestroyJobOrders']);

    Route::get('/workers', [JobOrderController::class, 'getWorkers']);

    // =============================================
    // 3. WORKER ACTIONS (WorkerActionController)
    // =============================================
    // Carpenter direct build
    Route::post('/carpenter/build', [WorkerActionController::class, 'carpenterBuild']);

    // Accept Jobs
    Route::patch('/job-orders/{casketRequest}/accept-carpent', [WorkerActionController::class, 'acceptCarpent']);
    Route::patch('/job-orders/{casketRequest}/accept-paint', [WorkerActionController::class, 'acceptPaint']);
    Route::patch('/job-orders/{casketRequest}/accept-design', [WorkerActionController::class, 'acceptDesign']);

    // Mark as Done (This triggers the inventory stock update)
    Route::patch('/job-orders/{casketRequest}/carpent', [WorkerActionController::class, 'carpent']);
    Route::patch('/job-orders/{casketRequest}/paint', [WorkerActionController::class, 'paint']);
    Route::patch('/job-orders/{casketRequest}/design', [WorkerActionController::class, 'design']);

    // =============================================
    // 4. DASHBOARDS & HISTORY (DashboardController)
    // =============================================
    Route::get('/dashboard/carpenter', [DashboardController::class, 'carpenterDashboard']);
    Route::get('/dashboard/painter', [DashboardController::class, 'painterDashboard']);
    Route::get('/dashboard/designer', [DashboardController::class, 'designerDashboard']);

    Route::get('/history/carpenter', [DashboardController::class, 'carpenterHistory']);
    Route::get('/history/painter', [DashboardController::class, 'painterHistory']);
    Route::get('/history/designer', [DashboardController::class, 'designerHistory']);
});
