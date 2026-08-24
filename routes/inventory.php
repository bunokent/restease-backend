<?php

use App\Http\Controllers\Inventory\ItemInventoryController;

Route::middleware('auth:sanctum')->prefix('inventory')->group(function () {
    Route::prefix('items')->group(function () {
        Route::get('/', [ItemInventoryController::class, 'index']);
        Route::post('/create', [ItemInventoryController::class, 'create']);
        Route::patch('/update', [ItemInventoryController::class, 'update']);
        Route::get('/{id}', [ItemInventoryController::class, 'show']);
    });
});
