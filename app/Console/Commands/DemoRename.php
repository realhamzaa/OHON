<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoRename extends Command
{
    protected $signature = 'ohon:demo-rename {email : Email of an admin of the organization that has the old demo data}';

    protected $description = 'Rename existing demo areas, centers and people to the Gaza names. Only renames rows with DEMO codes / 99000001-99000025 IDs. Nothing is deleted.';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower($this->argument('email')))->first();
        $m = $user ? Membership::where('user_id', $user->id)->where('is_active', true)->first() : null;
        if (! $m) {
            $this->error('No user with a membership found for this email.');

            return self::FAILURE;
        }
        $org = $m->organization_id;
        $n = 0;
        DB::transaction(function () use ($org, &$n) {
            foreach (DemoData::RENAME_AREAS as $code => $name) {
                $n += DB::table('areas')->where('organization_id', $org)->where('code', $code)->update(['name' => $name]);
            }
            foreach (DemoData::RENAME_CENTERS as $code => $name) {
                $n += DB::table('centers')->where('organization_id', $org)->where('code', $code)->update(['name' => $name]);
            }
            foreach (DemoData::NAMES as $i => $name) {
                $n += DB::table('beneficiaries')->where('organization_id', $org)->where('national_id', (string) (99000001 + $i))
                    ->update(['full_name' => $name, 'full_name_ar' => $name]);
            }
        });
        $this->info("Renamed {$n} rows. (Old demo data keeps its old structure; only names changed. New installs get the full Gaza hierarchy.)");

        return self::SUCCESS;
    }
}
