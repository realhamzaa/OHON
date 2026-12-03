<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StockAlerts extends Command
{
    protected $signature = 'ohon:stock-alerts';

    protected $description = 'Notify about low stock and batches close to expiry (once per day per alert).';

    public function handle(InventoryService $inv): int
    {
        foreach (DB::table('organizations')->pluck('id') as $org) {
            [$low, $exp] = $inv->sendAlerts($org);
            $this->info("org {$org}: low={$low} expiring={$exp}");
        }

        return self::SUCCESS;
    }
}
