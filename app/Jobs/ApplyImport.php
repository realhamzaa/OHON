<?php

namespace App\Jobs;

use App\Modules\Imports\Services\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ApplyImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 240;

    public function __construct(
        public string $organization,
        public string $batch,
        public string $token,
        public int $actorId,
        public array $updates,
        public ?string $listName,
    ) {}

    public function handle(ImportService $imports): void
    {
        $imports->processQueuedConfirmation($this->organization, $this->batch, $this->token, $this->actorId, $this->updates, $this->listName);
    }

    public function failed(Throwable $error): void
    {
        app(ImportService::class)->failConfirmation($this->organization, $this->batch, $this->token, 'تعذّر تنفيذ الدفعة. يمكنك مراجعة المعاينة وإعادة المحاولة.');
    }
}
