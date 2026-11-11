<?php

use App\Enums\RoleName;
use App\Http\Controllers\Announcement\AnnouncementController;
use App\Http\Controllers\PlanManagement\InclusionController;
use App\Http\Controllers\PlanManagement\ServicePackageController;

// PUBLIC — reachable by guests and any authenticated user. Returns active,
// in-window announcements targeted at everyone plus the caller's roles.
Route::get('announcements/active', [AnnouncementController::class, 'getActiveAnnouncements']);

// MANAGEMENT — admin and frontdesk only, gated by role.
Route::middleware(['auth:sanctum', 'role:'.RoleName::Admin->value.','.RoleName::Frontdesk->value])->prefix('announcements')->group(function () {
    Route::get('/roles', [AnnouncementController::class, 'getRoles']);
    Route::post('/create', [AnnouncementController::class, 'createAnnouncement']);
    Route::get('/', [AnnouncementController::class, 'getAnnouncements']);
    Route::get('/{id}', [AnnouncementController::class, 'getAnnouncementById']);
    Route::patch('/{id}/update', [AnnouncementController::class, 'updateAnnouncement']);
    Route::patch('/{id}/status/{status}', [AnnouncementController::class, 'updateAnnouncementStatus']);
    Route::delete('/{id}', [AnnouncementController::class, 'deleteAnnouncement']);
});

//   INCLUSIONS MANAGEMENT
Route::prefix('plan/inclusion')->group(function () {
    Route::get('/', [InclusionController::class, 'index']);
    Route::post('/create', [InclusionController::class, 'createInclusion']);
    Route::patch('/{id}/update', [InclusionController::class, 'updateInclusion']);
    Route::delete('/{id}/delete', [InclusionController::class, 'deleteInclusion']); // temp lang, inclusions doesnt have status yet
});

Route::prefix('plan/service-package')->group(function () {
    Route::get('/', [ServicePackageController::class, 'index']);
    Route::get('/caskets', [ServicePackageController::class, 'getCaskets']);
    Route::get('/{id}', [ServicePackageController::class, 'getServicePackageById']);
    Route::post('/create', [ServicePackageController::class, 'createServicePackage']);
    Route::patch('/{id}/update', [ServicePackageController::class, 'updateServicePackage']);
    Route::patch('/{id}/status/{status}', [ServicePackageController::class, 'updateServicePackageStatus']);
    Route::delete('/{id}/delete', [ServicePackageController::class, 'deleteServicePackage']);
});
