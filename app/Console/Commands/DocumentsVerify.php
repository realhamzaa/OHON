<?php

namespace App\Console\Commands;

use App\Modules\Documents\Services\DocumentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DocumentsVerify extends Command
{
    protected $signature = 'ohon:verify-documents';

    protected $description = 'Re-check the SHA-256 and signature of every issued document.';

    public function handle(DocumentService $svc): int
    {
        $bad = 0;
        foreach (DB::table('documents')->pluck('number') as $n) {
            $v = $svc->verify($n);
            if (! $v['hash_ok'] || ! $v['signature_ok']) {
                $this->error("FAILED: {$n}");
                $bad++;
            }
        }
        $bad ? $this->error("{$bad} document(s) failed.") : $this->info('All documents are intact.');

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
