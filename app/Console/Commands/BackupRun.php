<?php

namespace App\Console\Commands;

use App\Modules\Backup\Services\BackupService;
use Illuminate\Console\Command;

class BackupRun extends Command
{
    protected $signature = 'ohon:backup {--kind=daily : daily or manual}';

    protected $description = 'Create an encrypted database backup (daily ones follow the 7/4/3 retention).';

    public function handle(BackupService $svc): int
    {
        $kind = $this->option('kind') === 'manual' ? 'manual' : 'daily';
        $b = $svc->run($kind);
        if ($b->status !== 'ok') {
            $this->error('Backup failed: ' . $b->error);

            return self::FAILURE;
        }
        $this->info("Backup OK: {$b->file_name} (" . number_format((int) $b->size_bytes) . ' bytes)');

        return self::SUCCESS;
    }
}
