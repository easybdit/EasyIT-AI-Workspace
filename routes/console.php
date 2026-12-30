<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily backup at 2 AM (needs the scheduler: php artisan schedule:work, or cron).
Schedule::command('easyit:backup')->dailyAt('02:00');
