<?php

use App\Enums\RoleName;
use App\Http\Controllers\Inventory\CasketInventoryController;
use App\Http\Controllers\Inventory\ItemInventoryController;

Route::middleware(['auth:sanctum', 'role:'.RoleName::PropertyCustodian->value.','.RoleName::Admin->value])->prefix('inventory')->group(function () {
    Route::prefix('items')->group(function () {
        Route::get('/', [ItemInventoryController::class, 'index']);
        Route::get('/low-stock-count', [ItemInventoryController::class, 'countLowStockItems']);
        Route::get('/names', [ItemInventoryController::class, 'getItemsName']);
        Route::post('/create', [ItemInventoryController::class, 'create']);
        Route::patch('/adjust', [ItemInventoryController::class, 'adjust']);
        Route::patch('/update', [ItemInventoryController::class, 'update']);
        Route::get('/detail/{id}', [ItemInventoryController::class, 'showItemDetail']);
        Route::get('/{id}', [ItemInventoryController::class, 'show']);
    });

    Route::prefix('caskets')->group(function () {
        Route::get('/', [CasketInventoryController::class, 'index']);
        Route::get('/out-of-stock-count', [CasketInventoryController::class, 'countOutOfStock']);
        Route::patch('/adjust', [CasketInventoryController::class, 'adjust']);
        Route::get('/{id}', [CasketInventoryController::class, 'show']);
    });
});
