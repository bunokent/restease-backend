<?php

use App\Http\Controllers\Purchasing\SupplierController;

/**
 * ★─────── Purchasing ───────★
 */
Route::middleware('auth:sanctum')->prefix('suppliers')->group(function () {
    Route::get('/', [SupplierController::class, 'index']);
    Route::post('/create', [SupplierController::class, 'create']);
    Route::get('/{id}', [SupplierController::class, 'show']);
    Route::patch('/{id}/update', [SupplierController::class, 'update']);
});

