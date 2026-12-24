<?php

namespace App\Jobs;

use App\Modules\Imports\Services\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PrepareImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 240;

    public function __construct(public string $organization, public string $batch) {}

    public function handle(ImportService $imports): void
    {
        $imports->processQueuedPreview($this->organization, $this->batch);
    }

    public function failed(Throwable $error): void
    {
        app(ImportService::class)->failPreview($this->organization, $this->batch, 'تعذّرت المعالجة بعد إعادة المحاولة. راجع الملف ثم أعد رفعه.');
    }
}
