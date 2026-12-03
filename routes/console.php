<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily encrypted backup. Needs "php artisan schedule:run" every minute (see docs/DEPLOYMENT-AR.md).
\Illuminate\Support\Facades\Schedule::command('ohon:backup --kind=daily')->dailyAt(config('ohon.backup.time', '02:00'))->withoutOverlapping();
