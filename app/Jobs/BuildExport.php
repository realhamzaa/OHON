<?php

namespace App\Jobs;

use App\Models\User;
use App\Modules\Imports\Services\ExportData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BuildExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 240;
    public array $backoff = [10, 30];

    public function __construct(public string $id) {}

    public function handle(ExportData $data): void
    {
        $exports = fn () => DB::table('export_requests')->where('id', $this->id);
        $export = $exports()->where('status', 'pending')->first();
        if (! $export) {
            return;
        }
        $user = User::find($export->user_id);
        if (! $user || ! $data->allowed($user, $export->organization_id, $export->scope, json_decode($export->filters, true, flags: JSON_THROW_ON_ERROR))) {
            $this->failed();
            return;
        }

        $disk = Storage::disk('local');
        $path = 'exports/'.$export->organization_id.'/'.$export->id.'-'.Str::uuid().'.'.$export->format;
        $disk->makeDirectory(dirname($path));
        $previousLocale = app()->getLocale();
        $locale = json_decode($export->filters, true)['locale'] ?? $previousLocale;
        app()->setLocale($locale);
        try {
            $filename = DB::transaction(function () use ($data, $export, $disk, $path, $user) {
                if (DB::getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                    DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                }

                return $data->writeFile($export, $disk->path($path), $user);
            });
            $ready = $exports()->where('status', 'pending')->update([
                'status' => 'ready', 'path' => $path, 'filename' => $filename,
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            if (! $ready) {
                $disk->delete($path);
            }
        } catch (Throwable $error) {
            $disk->delete($path);
            throw $error;
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    public function failed(?Throwable $error = null): void
    {
        DB::table('export_requests')->where('id', $this->id)->where('status', 'pending')->update([
            'status' => 'failed', 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }
}
