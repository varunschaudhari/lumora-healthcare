<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Times are US Central, the business's timezone, so they stay outside working hours.
$central = (string) config('lumora.report_timezone');
$alerts = config('lumora.ops_email');

$nightly = [
    // Nightly encrypted backup (database and private files), then a check that it reads back.
    // withoutOverlapping: a slow backup is never started twice.
    Schedule::command('backup:run')->dailyAt('02:00')->timezone($central)->withoutOverlapping(),
    Schedule::command('backup:verify')->dailyAt('02:30')->timezone($central),

    // Raw spreadsheet data from finished imports is kept for 30 days, then deleted.
    Schedule::command('imports:purge-raw')->dailyAt('03:00')->timezone($central),
];

// A failed nightly job emails its error message (never patient information) to LUMORA_OPS_EMAIL.
if (is_string($alerts) && $alerts !== '') {
    foreach ($nightly as $event) {
        $event->emailOutputOnFailure($alerts);
    }
}

// Shared hosting has no long-running worker: each minute, process queued jobs
// (imports, large exports) for up to 50 seconds. Listed last so the jobs above
// start on time. The lock expires after 5 minutes if a worker dies.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);
