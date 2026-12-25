<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Raw spreadsheet data from finished imports is kept for 30 days, then deleted.
Schedule::command('imports:purge-raw')->dailyAt('03:00');
