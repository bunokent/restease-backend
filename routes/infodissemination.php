<?php

use App\Http\Controllers\Announcement\AnnouncementController;

Route::prefix('announcements')->group(function () {
    Route::post('/create', [AnnouncementController::class, 'createAnnouncement']);
    Route::get('/active', [AnnouncementController::class, 'getActiveAnnouncements']);
    Route::get('/', [AnnouncementController::class, 'getAnnouncements']);
    Route::get('/{id}', [AnnouncementController::class, 'getAnnouncementById']);
    Route::patch('/{id}/update', [AnnouncementController::class, 'updateAnnouncement']);
    Route::patch('/{id}/status/{status}', [AnnouncementController::class, 'updateAnnouncementStatus']);
    Route::delete('/{id}', [AnnouncementController::class, 'deleteAnnouncement']);
});
