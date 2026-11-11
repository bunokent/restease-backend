<?php

use App\Http\Controllers\ContactController;
use Illuminate\Support\Facades\Route;

/* Public contact form endpoint — no authentication required. */
Route::post('/contact', [ContactController::class, 'store']);
