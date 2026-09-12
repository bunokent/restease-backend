<?php

use App\Http\Controllers\PlanManagement\PlanController;

Route::prefix('plan/service-package')->group(function () {
    Route::get('/', [PlanController::class, 'index']);
});

/**
 * ★─────── Plan Subscription Management ───────★
 */
Route::prefix('plan/client')->group(function () {
    // ===== CLIENT MANAGEMENT =====
    Route::get('/s', [PlanController::class, 'getClients']);
    Route::get('/data', [PlanController::class, 'getClientData'])->middleware('auth:sanctum');
    Route::get('/{id}', [PlanController::class, 'getClient']);
    Route::post('/create', [PlanController::class, 'createClient']);
    Route::patch('/{id}/update', [PlanController::class, 'updateClient']);
    Route::patch('/{id}/{status}', [PlanController::class, 'updateClientStatus']);
    Route::post('/{id}/add-package', [PlanController::class, 'addPackage']);
    Route::patch('/package/{id}/update', [PlanController::class, 'updateClientPackage']);

    // ===== PAYMENT INVOICE MANAGEMENT =====
    Route::post('/payment-invoices/create', [PlanController::class, 'createPaymentInvoice']);
    Route::get('/payment-invoices/{id}', [PlanController::class, 'getPaymentInvoices']);
    Route::post('/payment-invoices/{id}/process-payment', [PlanController::class, 'processPayment']);
    Route::get('/payment-invoices/overdue', [PlanController::class, 'getOverdueInvoices']);
    Route::get('/payment-invoices/summary/{clientId}', [PlanController::class, 'getInvoiceSummary']);
});
