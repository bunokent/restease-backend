<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Charge monthly late interest on overdue payment batches (runs daily so a
// missed run is caught up on the next pass).
Schedule::command('batches:accrue-late-interest')->daily();
