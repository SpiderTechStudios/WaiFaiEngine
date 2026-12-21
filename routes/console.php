<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('enrollments:expire')->everyMinute();
Schedule::command('payments:reconcile-palmpesa')->everyMinute();
Schedule::command('payments:expire-pending')->everyFiveMinutes();
Schedule::command('enrollments:complete-paid')->everyMinute();
Schedule::command('access:expire')->everyMinute();
Schedule::command('mikrotik:sync')->everyMinute();
Schedule::command('omada:sync')->everyFiveMinutes();
Schedule::command('routers:notify-offline')->everyMinute();
