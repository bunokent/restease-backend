<?php

use App\Enums\RoleName;
use App\Http\Controllers\HRIS\EmployeeController;
use App\Http\Controllers\HRIS\EmployeeRoleController;
use App\Http\Controllers\HRIS\RoleController;

/**
 * ★─────── HRIS (HR Personnel & Admin) ───────★
 */
Route::middleware(['auth:sanctum', 'role:'.RoleName::HRPersonnel->value.','.RoleName::Admin->value])->prefix('employees')->group(function () {
    Route::get('/roles', [EmployeeRoleController::class, 'index']);
    Route::get('/{id}/roles', [EmployeeRoleController::class, 'show']);
    Route::patch('/{id}/roles/edit', [EmployeeRoleController::class, 'update']);

    Route::get('/', [EmployeeController::class, 'index']);
    Route::post('/create', [EmployeeController::class, 'create']);
    Route::get('/{id}', [EmployeeController::class, 'show']);
    Route::patch('/{id}/edit', [EmployeeController::class, 'update']);
});

/**
 * ★─────── METADATA ROUTES ───────★
 */
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/meta/roles', [RoleController::class, 'index']);
    Route::get('/meta/role-permissions', [RoleController::class, 'showRoleWithPermissions']);
});
