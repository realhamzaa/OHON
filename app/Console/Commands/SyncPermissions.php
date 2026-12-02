<?php

namespace App\Console\Commands;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\PermissionCatalog;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'ohon:sync-permissions';

    protected $description = 'Give every "org-admin" role all current permissions (additive, removes nothing). Run after updates that add permissions.';

    public function handle(): int
    {
        $count = 0;
        foreach (Role::where('slug', 'org-admin')->get() as $role) {
            foreach (PermissionCatalog::ALL as $slug) {
                $p = Permission::firstOrCreate(['slug' => $slug]);
                $role->permissions()->syncWithoutDetaching([$p->id]);
            }
            $count++;
        }
        $this->info("Updated {$count} admin role(s).");

        return self::SUCCESS;
    }
}
