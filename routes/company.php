<?php

use App\Http\Controllers\CompanyController;
use Illuminate\Support\Facades\Route;

/* Public — landing page can fetch company info without auth. */
Route::get('/company', [CompanyController::class, 'show']);

/* Admin + Frontdesk — update company info. */
Route::middleware(['auth:sanctum', 'role:admin,frontdesk'])->group(function () {
    Route::put('/company', [CompanyController::class, 'update']);
});
