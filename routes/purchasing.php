<?php

use App\Enums\RoleName;
use App\Http\Controllers\Purchasing\CashReturnController;
use App\Http\Controllers\Purchasing\DeliveryController;
use App\Http\Controllers\Purchasing\InvoiceController;
use App\Http\Controllers\Purchasing\InvoicePaymentController;
use App\Http\Controllers\Purchasing\PaymentBatchController;
use App\Http\Controllers\Purchasing\PaymentPurchaseController;
use App\Http\Controllers\Purchasing\POCreationController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\PurchaseRequestController;
use App\Http\Controllers\Purchasing\ReturnSlipController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Purchasing\SupplierItemController;

$pcAdminMiddleware = 'auth:sanctum,role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value;

/**
 * ★─────── Purchasing (Property Custodian & Admin) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('suppliers')->group(function () {
    Route::get('/', [SupplierController::class, 'index']);
    Route::get('/names', [SupplierController::class, 'names']);
    Route::post('/create', [SupplierController::class, 'create']);
    Route::get('/{id}', [SupplierController::class, 'show']);
    Route::patch('/{id}/update', [SupplierController::class, 'update']);
    Route::delete('/{id}', [SupplierController::class, 'destroy']);

    Route::get('/{id}/get-remaining-items', [SupplierItemController::class, 'getRemainingItems']);

    Route::get('/{id}/items', [SupplierItemController::class, 'index']);
    Route::post('/{id}/items/create', [SupplierItemController::class, 'create']);
    Route::patch('/{id}/items/update', [SupplierItemController::class, 'bulkUpdate']);
    Route::patch('/{id}/items/{supplier_item_id}/', [SupplierItemController::class, 'update']);
    Route::delete('/{id}/items/{supplier_item_id}', [SupplierItemController::class, 'destroy']);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('purchase-orders')->group(function () {
    Route::get('/', [PurchaseOrderController::class, 'index']);
    Route::get('/create', [PurchaseOrderController::class, 'createIndex']);
    Route::post('/create', [POCreationController::class, 'create']);
    Route::get('/restock', [PurchaseOrderController::class, 'restockIndex']);
    Route::get('/casket-restock', [PurchaseOrderController::class, 'casketRestockIndex']);
    Route::get('/bulk-create', [PurchaseOrderController::class, 'bulkCreateIndex']);
    Route::post('/bulk-create', [POCreationController::class, 'bulkCreate']);
    Route::get('/approved', [PurchaseOrderController::class, 'getApprovedPO']);
    Route::get('/status-count', [PurchaseOrderController::class, 'getStatusCount']);
    Route::get('/draft', [PurchaseOrderController::class, 'getDraftPOs']);
    Route::get('/{id}', [PurchaseOrderController::class, 'show']);
    Route::delete('/{id}', [PurchaseOrderController::class, 'destroy']);
    Route::patch('/{id}', [PurchaseOrderController::class, 'update']);
    Route::get('/{id}/update', [PurchaseOrderController::class, 'updateIndex']);
    Route::post('/{id}/approve', [PurchaseOrderController::class, 'approve']);
    Route::post('/{id}/decline', [PurchaseOrderController::class, 'decline']);
    Route::post('/{id}/mark-complete', [PurchaseOrderController::class, 'markAsCompleted']);
    // Closing a line short is the custodian's call; admins only review.
    Route::post('/{id}/items/{itemId}/cancel-remaining', [PurchaseOrderController::class, 'cancelRemaining'])
        ->middleware('role:'.RoleName::PropertyCustodian->value);
    // Cancelling a whole (undelivered) order is likewise the custodian's call.
    Route::post('/{id}/cancel', [PurchaseOrderController::class, 'cancel'])
        ->middleware('role:'.RoleName::PropertyCustodian->value);
    Route::post('/{id}/disbursements', [PurchaseOrderController::class, 'storeDisbursement']);
    Route::get('/{id}/receipt', [PurchaseOrderController::class, 'viewReceipt']);
    Route::get('/{id}/pdf', [PurchaseOrderController::class, 'downloadPdf']);
    Route::patch('/{id}/mark-pending', [PurchaseOrderController::class, 'markAsPending']);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('purchase-requests')->group(function () {
    Route::get('/', [PurchaseRequestController::class, 'index']);
    Route::get('/pending', [PurchaseRequestController::class, 'getPendingRequests']);
    Route::get('/pending-count', [PurchaseRequestController::class, 'countPendingRequests']);
    Route::get('/convert-to-po', [PurchaseRequestController::class, 'convertToPOIndex']);
    Route::post('/convert-to-po', [PurchaseRequestController::class, 'convertToPO']);
    Route::get('/{id}', [PurchaseRequestController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('deliveries')->group(function () {
    // Mutations belong to the property custodian only; admins get view-only access.
    $pcOnly = 'role:'.RoleName::PropertyCustodian->value;

    Route::get('/', [DeliveryController::class, 'index']);
    Route::get('/get-ids', [DeliveryController::class, 'getDeliveriesId']);
    Route::get('/pending-returns-count', [DeliveryController::class, 'getPendingDeliveryReturnsCount']);
    // Static routes must be declared before the `/{id}` wildcard.
    Route::get('/create', [DeliveryController::class, 'createIndex'])->middleware($pcOnly);
    Route::post('/create', [DeliveryController::class, 'create'])->middleware($pcOnly);
    Route::post('/return/create', [DeliveryController::class, 'createReturnDelivery'])->middleware($pcOnly);
    Route::patch('/{id}', [DeliveryController::class, 'update'])->middleware($pcOnly);
    Route::patch('/{id}/return/update', [DeliveryController::class, 'updateReturnDelivery'])->middleware($pcOnly);
    Route::get('/{id}', [DeliveryController::class, 'show']);
    Route::get('/{id}/update', [DeliveryController::class, 'updateIndex'])->middleware($pcOnly);
    Route::get('/{id}/return/update', [DeliveryController::class, 'updateReturnDeliveryIndex'])->middleware($pcOnly);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('return-slips')->group(function () {
    // Mutations belong to the property custodian only.
    $pcOnly = 'role:'.RoleName::PropertyCustodian->value;

    // Read endpoints are shared; administrators get view-only access.
    Route::get('/', [ReturnSlipController::class, 'index']);
    // Static routes must be declared before the `/{id}` wildcard.
    Route::get('/processing-count', [ReturnSlipController::class, 'processingCount']);
    Route::get('/create', [ReturnSlipController::class, 'createIndex'])->middleware($pcOnly);
    Route::post('/create', [ReturnSlipController::class, 'create'])->middleware($pcOnly);
    Route::get('/{id}', [ReturnSlipController::class, 'show']);
    Route::get('/{id}/pdf', [ReturnSlipController::class, 'downloadPdf']);
    Route::get('/{id}/update', [ReturnSlipController::class, 'updateIndex'])->middleware($pcOnly);
    Route::patch('/{id}', [ReturnSlipController::class, 'update'])->middleware($pcOnly);
    Route::post('/{id}/refund/create', [ReturnSlipController::class, 'createRefund'])->middleware($pcOnly);
    Route::patch('/{id}/refund/update', [ReturnSlipController::class, 'updateRefund'])->middleware($pcOnly);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('payment-batches')->group(function () {
    Route::get('/', [PaymentBatchController::class, 'index']);
    // Both the property custodian and the administrator can raise a batch.
    Route::post('/create', [PaymentBatchController::class, 'create']);
    Route::get('/unbatched', [PaymentBatchController::class, 'unbatched']);
    Route::get('/{id}', [PaymentBatchController::class, 'show']);
    Route::patch('/{id}', [PaymentBatchController::class, 'update']);
    // Recording a payment is the administrator's call.
    Route::post('/{id}/record-payment', [PaymentPurchaseController::class, 'storeForBatch'])
        ->middleware('role:'.RoleName::Admin->value);
});

/**
 * ★─────── Net 15 invoices (Property Custodian & Admin) ───────★
 *
 * Net 15 purchases are billed per delivery: each net_15 delivery gets an
 * invoice the custodian records, and those invoices are grouped into supplier
 * payment batches.
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('net-15')->group(function () {
    Route::get('/deliveries', [InvoiceController::class, 'netDeliveries']);
    Route::get('/deliveries/{deliveryId}/invoice-form', [InvoiceController::class, 'form']);
    Route::post('/deliveries/{deliveryId}/invoice', [InvoiceController::class, 'store']);
    Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
    Route::patch('/invoices/{id}', [InvoiceController::class, 'update']);

    // Invoice payments with receipt number and file upload
    Route::post('/invoices/{invoiceId}/payments', [InvoicePaymentController::class, 'store']);
});

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->group(function () {
    Route::get('/purchase-payments', [PaymentPurchaseController::class, 'index']);
    Route::get('/purchase-orders/{id}/payment-form', [PaymentPurchaseController::class, 'createIndex']);
    Route::post('/purchase-orders/{id}/record-payment', [PaymentPurchaseController::class, 'store']);
});

/**
 * ★─────── Cash Returns  ───────★
 *
 * Unused cash handed back against a cash disbursement. It is an issue, not a
 * request, so it lives with the purchasing cash flow. The property custodian,
 * HR personnel (against payroll disbursements) and the administrator manage it.
 */
$cashReturnRoles = 'role:'.RoleName::PropertyCustodian->value.','.RoleName::HRPersonnel->value.','.RoleName::Admin->value;

Route::middleware(['auth:sanctum', $cashReturnRoles])->prefix('cash-returns')->group(function () {
    Route::get('/', [CashReturnController::class, 'index']);
    Route::get('/{id}', [CashReturnController::class, 'show']);
    Route::get('/{id}/form', [CashReturnController::class, 'downloadForm']);
    // Only the administrator confirms the cash was received.
    Route::post('/{id}/receive', [CashReturnController::class, 'receive'])
        ->middleware('role:'.RoleName::Admin->value);
});

// Issue a cash return against the disbursement's remaining balance.
Route::middleware(['auth:sanctum', $cashReturnRoles])
    ->post('cash-disbursement-request/{id}/returns', [CashReturnController::class, 'store']);
