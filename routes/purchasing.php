<?php

use App\Http\Controllers\Purchasing\ItemController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Purchasing\SupplierItemController;

/**
 * ★─────── Purchasing ───────★
 */
Route::middleware('auth:sanctum')->prefix('suppliers')->group(function () {
    Route::get('/', [SupplierController::class, 'index']);
    Route::post('/create', [SupplierController::class, 'create']);
    Route::get('/{id}', [SupplierController::class, 'show']);
    Route::patch('/{id}/update', [SupplierController::class, 'update']);

    Route::get('/{id}/get-remaining-items', [SupplierItemController::class, 'getRemainingItems']);

    Route::post('/{id}/items/create', [SupplierItemController::class, 'create']);
    Route::patch('/{id}/items', [SupplierItemController::class, 'update']);
    Route::get('/{id}/items', [SupplierItemController::class, 'index']);
    Route::delete('/{id}/items/{supplierItemId}', [SupplierItemController::class, 'destroy']);
});


