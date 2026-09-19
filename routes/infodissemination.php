<?php

use App\Http\Controllers\Announcement\AnnouncementController;
use App\Http\Controllers\PlanManagement\InclusionController;
use App\Http\Controllers\PlanManagement\ServicePackageController;

Route::prefix('announcements')->group(function () {
    Route::get('/roles', [AnnouncementController::class, 'getRoles']);
    Route::post('/create', [AnnouncementController::class, 'createAnnouncement']);
    Route::get('/active', [AnnouncementController::class, 'getActiveAnnouncements']); // info: adding auth:sanctum may break this be ware!
    Route::get('/', [AnnouncementController::class, 'getAnnouncements']);
    Route::get('/{id}', [AnnouncementController::class, 'getAnnouncementById']);
    Route::patch('/{id}/update', [AnnouncementController::class, 'updateAnnouncement']);
    Route::patch('/{id}/status/{status}', [AnnouncementController::class, 'updateAnnouncementStatus']);
    Route::delete('/{id}', [AnnouncementController::class, 'deleteAnnouncement']);
    //    Route::patch('/{id}/toggle-pin', [AnnouncementController::class, 'togglePin']);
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
    Route::get('/{id}', [ServicePackageController::class, 'getServicePackageById']);
    Route::post('/create', [ServicePackageController::class, 'createServicePackage']);
    Route::patch('/{id}/update', [ServicePackageController::class, 'updateServicePackage']);
    Route::patch('/{id}/status/{status}', [ServicePackageController::class, 'updateServicePackageStatus']);
    Route::delete('/{id}/delete', [ServicePackageController::class, 'deleteServicePackage']);
});
