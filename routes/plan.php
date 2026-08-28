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
    Route::patch('/{id}/{status}', [PlanController::class, 'updateClientStatus']);

    // ===== PAYMENT INVOICE MANAGEMENT =====
    // Create single invoice - uses client_package_detail_id from request body
    Route::post('/payment-invoices/create', [PlanController::class, 'createPaymentInvoice']);

    // Get invoices for a specific client package detail
    Route::get('/payment-invoices/{clientPackageDetailId}', [PlanController::class, 'getPaymentInvoices']);

    // Get single invoice by ID
    Route::get('/payment-invoices/show/{id}', [PlanController::class, 'getPaymentInvoice']);

    // Process payment for an invoice
    Route::post('/payment-invoices/{id}/process-payment', [PlanController::class, 'processPayment']);

    // Cancel an invoice
    Route::post('/payment-invoices/{id}/cancel', [PlanController::class, 'cancelInvoice']);

    // Get overdue invoices
    Route::get('/payment-invoices/overdue', [PlanController::class, 'getOverdueInvoices']);

    // Get invoice summary for a client
    Route::get('/payment-invoices/summary/{clientId}', [PlanController::class, 'getInvoiceSummary']);
});
