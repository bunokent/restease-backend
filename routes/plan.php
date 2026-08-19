<?php

use App\Http\Controllers\PlanManagement\PlanController;

Route::prefix('plan/service-package')->group(function () {
    Route::get('/', [PlanController::class, 'index']);
    Route::post('/create', [PlanController::class, 'createServicePackage']);
    Route::patch('/{id}/update', [PlanController::class, 'updateServicePackage']);
    Route::patch('/{id}/status/{status}', [PlanController::class, 'updateServicePackageStatus']);
    Route::patch('/inclusion/{id}/update', [PlanController::class, 'updateInclusion']);
    Route::post('/add-inclusion/{id}', [PlanController::class, 'addInclusion']);
});

/**
 * ★─────── Plan Subscription Management System  ───────★
 */
Route::prefix('plan/client')->group(function () {
    Route::get('/s', [PlanController::class, 'getClients']);
    Route::get('/{id}', [PlanController::class, 'getClient']);
    Route::post('/create', [PlanController::class, 'createClient']);
    Route::patch('/{id}/update', [PlanController::class, 'updateClient']);
    Route::post('/{id}/create-payment-invoice', [PlanController::class, 'createPaymentInvoice']);
    Route::patch('/{id}/{status}', [PlanController::class, 'updateClientStatus']);
});
