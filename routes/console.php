<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily backup at 2 AM (needs the scheduler: php artisan schedule:work, or cron).
\Illuminate\Support\Facades\Schedule::command('ewu:backup')->dailyAt('02:00');
