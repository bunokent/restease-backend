<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HRIS\EmployeeController;
use App\Http\Controllers\HRIS\EmployeeRoleController;
use App\Http\Controllers\HRIS\RoleController;
use App\Http\Controllers\ManufacturingController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\Purchasing\SupplierController;
use Illuminate\Support\Facades\Route;

/**
 * ============================================
 *
 * CREED ROUTES
 *
 * ============================================
 */

/**
 * ★─────── Authentication ───────★
 */
Route::prefix('auth')->group(function () {
    Route::get('/validate', [AuthController::class, 'validateToken']);
    Route::post('/forgot-password', [AuthController::class, 'requestPasswordReset']);
    Route::patch('/update-password', [AuthController::class, 'updatePassword']);

    Route::post('/login', [AuthController::class, 'loginUser']);

    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/logout', [AuthController::class, 'logoutUser'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'getUser'])->middleware('auth:sanctum');
});

/**
 * ★─────── HRIS ───────★
 */
Route::middleware('auth:sanctum')->prefix('employees')->group(function () {
    Route::get('/roles', [EmployeeRoleController::class, 'index']);
    Route::get('/{id}/roles', [EmployeeRoleController::class, 'show']);
    Route::patch('/{id}/roles/edit', [EmployeeRoleController::class, 'update']);

    Route::get('/', [EmployeeController::class, 'index']);
    Route::post('/create', [EmployeeController::class, 'create']);
    Route::get('/{id}', [EmployeeController::class, 'show']);
    Route::patch('/{id}/edit', [EmployeeController::class, 'update']);
});

/**
 * ★─────── Purchasing ───────★
 */
Route::middleware('auth:sanctum')->prefix('suppliers')->group(function () {
    Route::get('/', [SupplierController::class, 'index']);
    Route::post('/create', [SupplierController::class, 'create']);
    Route::get('/{id}', [SupplierController::class, 'show']);
    Route::patch('/{id}/update', [SupplierController::class, 'update']);
});

/**
 * ★─────── METADATA ROUTES ───────★
 */
Route::get('/meta/roles', [RoleController::class, 'index']);
Route::get('/meta/role-permissions', [RoleController::class, 'showRoleWithPermissions']);

/**
 * ============================================
 *
 * END OF CREED ROUTES
 *
 * ============================================
 */
Route::prefix('plan/service-package')->group(function () {
    Route::post('/create', [PlanController::class, 'createServicePackage']);
    Route::patch('/{id}/update', [PlanController::class, 'updateServicePackage']);
    Route::patch('/{id}/status/{status}', [PlanController::class, 'updateServicePackageStatus']);
    Route::patch('/inclusion/{id}/update', [PlanController::class, 'updateInclusion']);
    Route::post('/add-inclusion/{id}', [PlanController::class, 'addInclusion']);
});

/**
 * ============================================
 *
 * PSYCHE ROUTES
 *
 * ============================================
 */

/**
 * ★─────── Plan Subscription Management System  ───────★
 */
Route::prefix('plan/client')->group(function () {
    Route::get('/s', [PlanController::class, 'getClients']);
    Route::get('/{id}', [PlanController::class, 'getClient']);
    Route::get('/status/{status}', [PlanController::class, 'getClientsByStatus']);

    Route::patch('/{id}/update', [PlanController::class, 'updateClient']);

    Route::post('/create', [PlanController::class, 'createClient']);
    Route::post('/{id}/create-payment-invoice', [PlanController::class, 'createPaymentInvoice']);
});

/**
 * ============================================
 *
 * 6ab ROUTES
 *
 * ============================================
 */
Route::prefix('announcements')->group(function () {
    Route::post('/create', [AnnouncementController::class, 'createAnnouncement']);
    Route::get('/active', [AnnouncementController::class, 'getActiveAnnouncements']);
    Route::get('/', [AnnouncementController::class, 'getAnnouncements']);
    Route::get('/{id}', [AnnouncementController::class, 'getAnnouncementById']);
    Route::patch('/{id}/update', [AnnouncementController::class, 'updateAnnouncement']);
    Route::patch('/{id}/status/{status}', [AnnouncementController::class, 'updateAnnouncementStatus']);
    Route::delete('/{id}', [AnnouncementController::class, 'deleteAnnouncement']);

});

/*
|--------------------------------------------------------------------------
| Manufacturing & Production Routes
|--------------------------------------------------------------------------
*/

Route::prefix('manufacturing')->group(function () {
    // Casket Catalog
    Route::get('/caskets', [ManufacturingController::class, 'index']);
    Route::get('/caskets/options', [ManufacturingController::class, 'options']);
    Route::post('/caskets', [ManufacturingController::class, 'store']);
    Route::get('/caskets/{casket}', [ManufacturingController::class, 'show']);
    Route::put('/caskets/{casket}', [ManufacturingController::class, 'update']);
    Route::delete('/caskets/{casket}', [ManufacturingController::class, 'destroy']);

    // Job Orders
    Route::get('/job-orders', [ManufacturingController::class, 'indexJobOrders']);
    Route::post('/job-orders', [ManufacturingController::class, 'storeJobOrder']);
    Route::get('/job-orders/{casketRequest}', [ManufacturingController::class, 'showJobOrder']);
    Route::put('/job-orders/{casketRequest}', [ManufacturingController::class, 'updateJobOrder']);
    Route::delete('/job-orders/{casketRequest}', [ManufacturingController::class, 'destroyJobOrder']);
});
