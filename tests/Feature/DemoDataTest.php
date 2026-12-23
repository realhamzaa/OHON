<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_command_builds_an_active_campaign_once(): void
    {
        $org = Organization::create(['name' => 'a', 'slug' => 'a']);
        $user = User::factory()->create(['email' => 'admin@example.com']);
        $role = Role::create(['organization_id' => $org->id, 'name' => 'Admin', 'slug' => 'admin']);
        foreach (PermissionCatalog::ALL as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'role_id' => $role->id]);

        $this->artisan('ohon:demo', ['email' => 'admin@example.com'])->assertSuccessful();

        $c = Campaign::where('code', 'DEMO')->firstOrFail();
        $this->assertSame('active', $c->status);
        $this->assertSame($org->id, $c->organization_id);
        $this->assertSame(25, Beneficiary::count());      // 23 household members + 2 singles
        $this->assertSame(6 + 2, Entitlement::count());  // 6 households and 2 individually eligible people

        $this->assertSame(8, \Illuminate\Support\Facades\DB::table('distribution_assignments')->count()); // every entitlement got a center
        $this->assertSame(1, \App\Modules\Geo\Models\Area::where('name', 'الرمال')->count());
        $this->assertSame(1, \App\Modules\Geo\Models\Area::where('name', 'الشجاعية')->count());
        $this->assertSame(5, \App\Modules\Core\Models\Center::count());
        $this->assertSame(count(\App\Console\Commands\DemoData::NAMES), Beneficiary::count());

        $this->artisan('ohon:demo', ['email' => 'admin@example.com'])->assertFailed(); // second run changes nothing
        $this->assertSame(25, Beneficiary::count());
    }

    public function test_demo_rename_only_renames_demo_rows(): void
    {
        $org = Organization::create(['name' => 'a', 'slug' => 'a']);
        $user = User::factory()->create(['email' => 'admin@example.com']);
        $role = Role::create(['organization_id' => $org->id, 'name' => 'Admin', 'slug' => 'admin']);
        Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'role_id' => $role->id]);
        $keep = \App\Modules\Core\Models\Center::create(['organization_id' => $org->id, 'name' => 'Real Center', 'code' => 'REAL']);
        $old = \App\Modules\Core\Models\Center::create(['organization_id' => $org->id, 'name' => 'old', 'code' => 'DEMO-N']);

        $this->artisan('ohon:demo-rename', ['email' => 'admin@example.com'])->assertSuccessful();
        $this->assertSame('Real Center', $keep->fresh()->name);
        $this->assertSame('مركز توزيع مدينة غزة', $old->fresh()->name);
    }
}
