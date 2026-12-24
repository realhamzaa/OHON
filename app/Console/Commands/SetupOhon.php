<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SetupOhon extends Command
{
    protected $signature = 'ohon:setup {email} {--username= : Login name (letters, digits, . _ -)} {--name=Admin} {--org=Demo Organization} {--center=Main Center}';

    protected $description = 'Create the first organization, center, admin role and admin user (non-destructive).';

    public function handle(): int
    {
        if (Organization::withTrashed()->exists()) {
            $this->error('OHON already has an organization.');

            return self::FAILURE;
        }
        $email = mb_strtolower($this->argument('email'));
        if (User::where('email', $email)->exists()) {
            $this->error('A user with this email already exists.');

            return self::FAILURE;
        }
        $username = $this->option('username') ? mb_strtolower(trim($this->option('username'))) : null;
        if ($username !== null && ($err = \App\Modules\Access\Services\UsernameRule::error($username))) {
            $this->error($err);

            return self::FAILURE;
        }
        $password = $this->secret('Temporary password (min 8 characters)');
        if (strlen((string) $password) < 8) {
            $this->error('Password too short.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $password, $username) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE organizations IN SHARE ROW EXCLUSIVE MODE');
            }
            if (Organization::withTrashed()->exists()) {
                throw new \RuntimeException('OHON already has an organization.');
            }
            $org = Organization::create(['name' => $this->option('org'), 'slug' => Str::slug($this->option('org')).'-'.Str::lower(Str::random(4))]);
            Center::create(['organization_id' => $org->id, 'name' => $this->option('center'), 'code' => 'C1']);
            $role = Role::create(['organization_id' => $org->id, 'name' => 'Organization Admin', 'slug' => 'org-admin']);
            foreach (PermissionCatalog::ALL as $slug) {
                $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug])->id);
            }
            $user = User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
            $user->forceFill(['username' => $username])->save();
            $user->forceFill(['must_change_password' => true])->save();
            Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'role_id' => $role->id]);
        });

        $this->info("Created. Log in with {$email}; you will be asked to change the password.");

        return self::SUCCESS;
    }
}
