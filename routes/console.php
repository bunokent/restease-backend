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

// Monitor client package overdue payments and update statuses
// (inactivate after 3 consecutive months, lapse after 6 consecutive months
// or re-lapse after reinstatement). Runs on the first day of each month.
Schedule::command('packages:monitor-overdue')->monthly();

// Drop a daily low / out-of-stock summary in every Property Custodian's bell.
Schedule::command('inventory:stock-alert')->daily();

// Alert admins and property custodians when wake equipment stays with a case
// past the configurable day limit (default 40 days).
Schedule::command('wake-items:check-overdue')->daily();
