<?php

use App\Http\Controllers\PlanManagement\ClientPlanController;

// Fetch service packages
Route::prefix('plan/packages')->group(function () {
    Route::get('/', [ClientPlanController::class, 'index']);
});

/**
 * ★─────── Plan Subscription Management ───────★
 */
Route::prefix('plan/client')->group(function () {
    // ===== CLIENT MANAGEMENT =====
    Route::get('/s', [ClientPlanController::class, 'getClients']);
    Route::get('/data', [ClientPlanController::class, 'getClientData'])->middleware('auth:sanctum');
    Route::get('/{id}', [ClientPlanController::class, 'getClient']);
    Route::post('/create', [ClientPlanController::class, 'createClient']);
    Route::patch('/{id}/update', [ClientPlanController::class, 'updateClient']);
    Route::patch('/{id}/{status}', [ClientPlanController::class, 'updateClientStatus']);
    Route::post('/{id}/add-package', [ClientPlanController::class, 'addPackage']);
    Route::patch('/package/{id}/update', [ClientPlanController::class, 'updateClientPackage']);

    // ===== PAYMENT INVOICE MANAGEMENT =====
    Route::post('/payment-invoices/create', [ClientPlanController::class, 'createPaymentInvoice']);
    Route::get('/payment-invoices/{id}', [ClientPlanController::class, 'getPaymentInvoices']);
    Route::post('/payment-invoices/{id}/process-payment', [ClientPlanController::class, 'processPayment']);
    Route::get('/payment-invoices/overdue', [ClientPlanController::class, 'getOverdueInvoices']);
    Route::get('/payment-invoices/summary/{clientId}', [ClientPlanController::class, 'getInvoiceSummary']);

});
