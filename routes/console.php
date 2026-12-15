<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('eet:requeue')->everyMinute();
Schedule::command('eet:canary')->everyFifteenMinutes();
Schedule::command('eet:warn')->hourly();
Schedule::command('ops:watchdog')->everyFiveMinutes();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
