<?php

namespace App\Jobs;

use App\Models\User;
use App\Modules\Access\Services\AccessService;
use App\Modules\Imports\Services\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReviewImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 240;
    public int $tries = 3;

    public function __construct(public string $org, public string $batch, public string $token, public array $action, public int $actor) {}

    public function handle(ImportService $imports, AccessService $access): void
    {
        $user = User::find($this->actor);
        if (!$user?->is_active || !$access->can($user, $this->org, 'imports.manage')
            || ($this->action['action'] === 'distinct' && (!$access->can($user, $this->org, 'beneficiaries.view')
                || !$access->can($user, $this->org, 'beneficiaries.manage')))) {
            $imports->failReview($this->org, $this->batch, $this->token, __('لم تعد صلاحية الاستيراد متاحة.'));
            return;
        }
        try {
            $imports->review($this->org, $this->batch, $this->action, $user, $this->token);
        } catch (ValidationException $exception) {
            $imports->failReview($this->org, $this->batch, $this->token, $exception->validator->errors()->first());
        }
    }

    public function failed(Throwable $error): void
    {
        app(ImportService::class)->failReview($this->org, $this->batch, $this->token, __('تعذّرت إعادة فحص الدفعة.'));
    }
}
