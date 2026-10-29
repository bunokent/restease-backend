<?php

use App\Enums\RoleName;
use App\Http\Controllers\ResourceManagement\VehicleController;

Route::middleware([
    'auth:sanctum',
    'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value,
])->prefix('vehicles')->group(function () {
    Route::get('/', [VehicleController::class, 'index']);
    Route::post('/', [VehicleController::class, 'store']);
    Route::get('/{id}', [VehicleController::class, 'show']);
    Route::put('/{id}', [VehicleController::class, 'update']);
    Route::patch('/{id}/status', [VehicleController::class, 'updateStatus']);
    Route::delete('/{id}', [VehicleController::class, 'destroy']);
});
