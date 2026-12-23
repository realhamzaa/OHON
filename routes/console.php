<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired export files are private and kept on disk for one day.
\Illuminate\Support\Facades\Schedule::call(function () {
    $exports = \Illuminate\Support\Facades\DB::table('export_requests');
    $disk = \Illuminate\Support\Facades\Storage::disk('local');
    (clone $exports)->where('status', 'ready')->where('finished_at', '<', now()->subDay())
        ->chunkById(100, function ($rows) use ($exports, $disk) {
            foreach ($rows as $row) {
                if ($disk->delete($row->path)) {
                    (clone $exports)->where('id', $row->id)->update(['status' => 'expired', 'path' => null, 'updated_at' => now()]);
                }
            }
        });
})->name('ohon-expired-exports')->hourly()->withoutOverlapping();

// Daily encrypted backup. Needs "php artisan schedule:run" every minute (see docs/DEPLOYMENT-AR.md).
\Illuminate\Support\Facades\Schedule::command('ohon:backup --kind=daily')->dailyAt(config('ohon.backup.time', '02:00'))->withoutOverlapping();
