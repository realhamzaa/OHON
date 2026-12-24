<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\BeneficiaryHistory;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Models\AssignmentChange;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function org(string $s = 'a'): Organization
    {
        return Organization::create(['name' => $s, 'slug' => $s]);
    }

    private function admin(Organization $o): User
    {
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, 'admin')->id]);

        return $u;
    }

    private function ben(Organization $o, string $nid, string $name = 'N')
    {
        return (new BeneficiaryService())->create($o->id, ['full_name' => $name.$nid, 'national_id' => $nid]);
    }

    public function test_all_admin_pages_render_for_admin(): void
    {
        $o = $this->org();
        $a = $this->admin($o);
        $b = $this->ben($o, '1');
        $h = (new HouseholdService())->create($o->id, 'H1');
        foreach (['/admin/beneficiaries', '/admin/beneficiaries/create', "/admin/beneficiaries/{$b->id}", "/admin/beneficiaries/{$b->id}/edit",
            '/admin/households', "/admin/households/{$h->id}", '/admin/geo', '/admin/campaigns', '/admin/users', "/admin/users/{$a->id}"] as $url) {
            $this->actingAs($a)->get($url)->assertOk();
        }
    }

    public function test_pages_need_permission(): void
    {
        $o = $this->org();
        $u = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'none', 'slug' => 'none']);
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role->id]);
        foreach (['/admin/beneficiaries', '/admin/households', '/admin/geo', '/admin/campaigns', '/admin/users'] as $url) {
            $this->actingAs($u)->get($url)->assertForbidden();
        }
        $this->actingAs($u)->post('/admin/beneficiaries', ['full_name' => 'x', 'national_id' => '1'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/beneficiaries')->assertForbidden(); // no membership at all
    }

    public function test_beneficiary_create_duplicate_search_and_isolation(): void
    {
        $o = $this->org();
        $other = $this->org('b');
        $a = $this->admin($o);

        $this->actingAs($a)->post('/admin/beneficiaries', ['full_name' => 'أحمد', 'national_id' => ' 0123 '])->assertRedirect();
        $this->assertSame('0123', Beneficiary::firstOrFail()->national_id);

        $this->actingAs($a)->post('/admin/beneficiaries', ['full_name' => 'ثاني', 'national_id' => '0123'])->assertSessionHasErrors('national_id');
        $this->assertSame(1, Beneficiary::count());
        $this->actingAs($a)->post('/admin/beneficiaries', ['full_name' => '', 'national_id' => ''])->assertSessionHasErrors(['full_name', 'national_id']);

        $theirs = $this->ben($other, '555', 'Hidden');
        $this->actingAs($a)->get("/admin/beneficiaries/{$theirs->id}")->assertNotFound();
        $this->actingAs($a)->put("/admin/beneficiaries/{$theirs->id}", ['full_name' => 'x', 'national_id' => '555'])->assertNotFound();
        $this->actingAs($a)->get('/admin/beneficiaries?q=555')->assertOk()->assertDontSee('Hidden');
        $this->actingAs($a)->get('/admin/beneficiaries?q=0123')->assertOk()->assertSee('أحمد');
    }

    public function test_beneficiary_update_keeps_history(): void
    {
        $o = $this->org();
        $a = $this->admin($o);
        $b = $this->ben($o, '1', 'Old');
        $this->actingAs($a)->put("/admin/beneficiaries/{$b->id}", ['full_name' => 'New Name', 'national_id' => '1', 'is_active' => 1])->assertRedirect();
        $this->assertSame('New Name', $b->fresh()->full_name);
        $this->assertSame('Old1', BeneficiaryHistory::first()->old_values['full_name']);
    }

    public function test_household_members_transfer_head_and_address(): void
    {
        $o = $this->org();
        $other = $this->org('b');
        $a = $this->admin($o);
        $b1 = $this->ben($o, '1');
        $b2 = $this->ben($o, '2');
        $foreign = $this->ben($other, '9');

        $this->actingAs($a)->post('/admin/households', ['code' => 'H1'])->assertRedirect();
        $this->actingAs($a)->post('/admin/households', ['code' => 'H1'])->assertSessionHasErrors('code');
        $h1 = Household::where('code', 'H1')->firstOrFail();
        $h2 = (new HouseholdService())->create($o->id, 'H2');

        $this->actingAs($a)->post("/admin/households/{$h1->id}/members", ['national_id' => '1', 'head' => 1])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/households/{$h1->id}/members", ['national_id' => '2'])->assertSessionHasNoErrors();
        $this->assertSame(2, HouseholdMember::where('household_id', $h1->id)->whereNull('left_at')->count());
        $this->assertTrue($b1->currentMembership()->first()->is_head);

        $this->actingAs($a)->post("/admin/households/{$h1->id}/members", ['national_id' => '1'])->assertSessionHasErrors('national_id'); // already here
        $this->actingAs($a)->post("/admin/households/{$h1->id}/members", ['national_id' => '9'])->assertSessionHasErrors('national_id'); // other org

        $this->actingAs($a)->post("/admin/households/{$h2->id}/members", ['national_id' => '2'])->assertSessionHasNoErrors(); // transfer
        $this->assertSame(2, HouseholdMember::where('beneficiary_id', $b2->id)->count());
        $this->assertSame($h2->id, $b2->currentMembership()->first()->household_id);

        $this->actingAs($a)->post("/admin/households/{$h2->id}/head/{$b2->id}")->assertSessionHasNoErrors();
        $this->assertTrue($b2->currentMembership()->first()->is_head);
        $this->actingAs($a)->delete("/admin/households/{$h2->id}/members/{$b2->id}")->assertSessionHasNoErrors();
        $this->assertNull($b2->currentMembership()->first());

        $area = (new AreaService())->create($o->id, 'city', 'C', 'C');
        $this->actingAs($a)->post("/admin/households/{$h1->id}/address", ['area_id' => $area->id, 'address_line' => 'one'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/households/{$h1->id}/address", ['area_id' => $area->id, 'address_line' => 'two'])->assertSessionHasNoErrors();
        $this->assertSame(2, HouseholdAddress::where('household_id', $h1->id)->count());
        $this->assertSame(1, HouseholdAddress::where('household_id', $h1->id)->whereNull('valid_to')->count());
        $this->actingAs($a)->post("/admin/households/{$h1->id}/address", [])->assertSessionHasErrors('area_id');
    }

    public function test_centers_and_areas(): void
    {
        $o = $this->org();
        $a = $this->admin($o);
        $this->actingAs($a)->post('/admin/geo/areas', ['level' => 'city', 'name' => 'City', 'code' => 'CT'])->assertSessionHasNoErrors();
        $city = Area::firstOrFail();
        $this->actingAs($a)->post('/admin/geo/centers', ['name' => 'C1', 'code' => 'X', 'geo_path'=>[$city->id]])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/geo/centers', ['name' => 'C2', 'code' => 'X', 'geo_path'=>[$city->id]])->assertSessionHasErrors('code');
        $center = Center::firstOrFail();
        $this->actingAs($a)->post('/admin/geo/areas', ['level' => 'other', 'custom_level' => 'block', 'name' => 'B', 'code' => 'B1', 'parent_id' => $city->id])->assertSessionHasNoErrors();
        $this->assertSame('block', Area::where('code', 'B1')->first()->level);

        $this->actingAs($a)->post("/admin/geo/areas/{$city->id}/centers", ['center_id' => $center->id, 'is_default' => 1])->assertSessionHasNoErrors();
        $this->assertSame($center->id, (new AreaService())->defaultCenter($city)->id);
        $this->actingAs($a)->post("/admin/geo/centers/{$center->id}/toggle");
        $this->assertFalse($center->fresh()->is_active);

        $foreign = Center::create(['organization_id' => $this->org('b')->id, 'name' => 'F', 'code' => 'F']);
        $this->actingAs($a)->post("/admin/geo/areas/{$city->id}/centers", ['center_id' => $foreign->id])->assertSessionHasErrors('center_id');
        $this->actingAs($a)->post("/admin/geo/centers/{$foreign->id}/toggle")->assertNotFound();
    }

    public function test_campaign_flow_end_to_end(): void
    {
        $o = $this->org();
        $a = $this->admin($o);
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $c1 = Center::create(['organization_id' => $o->id, 'name' => 'c1', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $o->id, 'name' => 'c2', 'code' => 'C2']);
        $areas->mapCenter($city, $c1, true);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $hs->addMember($h, $this->ben($o, '1'), true);
        $hs->addMember($h, $this->ben($o, '2'));
        $hs->changeAddress($h, $city, 'x');

        $this->actingAs($a)->post('/admin/aid-types', ['name' => 'Food', 'code' => 'F', 'unit' => 'parcel'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/campaigns', ['name' => 'W', 'code' => 'W'])->assertSessionHasNoErrors();
        $c = Campaign::firstOrFail();
        $typeId = DB::table('aid_types')->value('id');

        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/status", ['to' => 'approved'])->assertSessionHasErrors('status'); // draft -> approved not allowed
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/items", ['aid_type_id' => $typeId, 'mode' => 'household', 'base_quantity' => 10, 'per_member_quantity' => 5])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/status", ['to' => 'preparing'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/entitlements")->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/assignments/generate")->assertSessionHasNoErrors();
        $this->assertSame(1, Entitlement::count());
        $this->assertSame('20.00', (string) Entitlement::first()->items()->first()->entitled_quantity); // 10 + 5*2
        $this->assertSame($c1->id, DistributionAssignment::first()->center_id);

        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/status", ['to' => 'approved'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/status", ['to' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('active', $c->fresh()->status);
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/items", ['aid_type_id' => $typeId, 'mode' => 'household', 'base_quantity' => 99])->assertSessionHasErrors('status'); // locked

        $as = DistributionAssignment::first();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/assignments/{$as->id}/reassign", ['center_id' => $c2->id, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/assignments/{$as->id}/reassign", ['center_id' => $c2->id, 'reason' => 'closer'])->assertSessionHasNoErrors();
        $this->assertSame($c2->id, $as->fresh()->center_id);
        $this->assertTrue(AssignmentChange::first()->after_approval);

        $this->actingAs($a)->get("/admin/campaigns/{$c->id}")->assertOk();
        $this->actingAs($a)->get("/admin/campaigns/{$c->id}/assignments")->assertOk()->assertSee('H1');

        $e = Entitlement::first();
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/entitlements/{$e->id}/close", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($a)->post("/admin/campaigns/{$c->id}/entitlements/{$e->id}/close", ['reason' => 'moved'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $e->fresh()->status);
    }

    public function test_campaign_approval_needs_the_approve_permission(): void
    {
        $o = $this->org();
        $mgr = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'm', 'slug' => 'm']);
        foreach (['campaigns.view', 'campaigns.manage'] as $p) {
            $role->permissions()->attach(\App\Modules\Access\Models\Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $mgr->id, 'organization_id' => $o->id, 'role_id' => $role->id]);

        $svc = new \App\Modules\Campaigns\Services\CampaignService();
        $t = $svc->createAidType($o->id, 'F', 'F');
        $c = $svc->create($o->id, 'W', 'W');
        $svc->setAidItem($c, $t, 'individual', 1);
        $svc->transition($c, 'preparing');

        $this->actingAs($mgr)->post("/admin/campaigns/{$c->id}/status", ['to' => 'approved'])->assertSessionHasErrors('permission');
        $this->assertSame('preparing', $c->fresh()->status);
    }

    public function test_users_create_deactivate_sessions_and_reset(): void
    {
        $o = $this->org();
        $other = $this->org('b');
        $a = $this->admin($o);
        $center = Center::create(['organization_id' => $o->id, 'name' => 'c', 'code' => 'C']);

        $area=(new AreaService())->create($o->id,'city','Fixture City','STAFF');
        $this->actingAs($a)->post('/admin/users', [
            'national_id'=>'000000701','date_of_birth'=>'1990-12-10','gender'=>'male','mobile'=>'0591234567','geo_path'=>[$area->id],'address_line'=>'Fixture address',
            'name' => 'Clerk', 'email' => 'clerk@example.com', 'username' => 'Clerk.One', 'template' => 'distribution_clerk',
            'center_id' => $center->id, 'password' => 'temp-pass-123',
        ])->assertSessionHasNoErrors();
        $clerk = User::where('email', 'clerk@example.com')->firstOrFail();
        $this->assertSame('clerk.one', $clerk->username);
        $this->assertTrue($clerk->must_change_password);
        $m = Membership::where('user_id', $clerk->id)->firstOrFail();
        $this->assertSame($center->id, $m->center_id);
        $this->assertTrue(\App\Modules\Access\Models\Role::find($m->role_id)->permissions()->where('slug', 'distribution.deliver')->exists());

        $this->actingAs($a)->post('/admin/users', ['name' => 'X', 'email' => 'clerk@example.com', 'template' => 'admin', 'password' => 'temp-pass-123'])->assertSessionHasErrors('email');
        $this->actingAs($a)->post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'username' => 'clerk.one', 'template' => 'admin', 'password' => 'temp-pass-123'])->assertSessionHasErrors('username');
        $this->actingAs($a)->post('/admin/users', ['name' => 'X', 'email' => 'y@example.com', 'template' => 'admin', 'password' => 'short'])->assertSessionHasErrors('password');

        foreach (['s1', 's2'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $clerk->id, 'payload' => 'x', 'last_activity' => time()]);
        }
        $this->actingAs($a)->get("/admin/users/{$clerk->id}")->assertOk();
        $this->actingAs($a)->delete("/admin/users/{$clerk->id}/sessions/s1");
        $this->assertSame(['s2'], DB::table('sessions')->where('user_id', $clerk->id)->pluck('id')->all());

        $this->actingAs($a)->post("/admin/users/{$clerk->id}/deactivate")->assertSessionHasNoErrors();
        $this->assertFalse($clerk->fresh()->is_active);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $clerk->id)->count());
        $this->actingAs($a)->post("/admin/users/{$clerk->id}/reactivate");
        $this->assertTrue($clerk->fresh()->is_active);

        $this->actingAs($a)->post("/admin/users/{$a->id}/deactivate")->assertSessionHasErrors('user'); // not yourself

        $this->actingAs($a)->post("/admin/users/{$clerk->id}/password", ['password' => 'another-temp-1'])->assertSessionHasNoErrors();
        $this->assertTrue($clerk->fresh()->must_change_password);

        $stranger = User::factory()->create();
        Membership::create(['user_id' => $stranger->id, 'organization_id' => $other->id, 'role_id' => RoleTemplates::ensure($other->id, 'admin')->id]);
        $this->actingAs($a)->get("/admin/users/{$stranger->id}")->assertNotFound();
        $this->actingAs($a)->post("/admin/users/{$stranger->id}/deactivate")->assertNotFound();
        $this->assertTrue($stranger->fresh()->is_active);
    }

    public function test_sync_permissions_command_and_templates_are_additive(): void
    {
        $o = $this->org();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'Organization Admin', 'slug' => 'org-admin']);
        $this->assertSame(0, $role->permissions()->count());
        $this->artisan('ohon:sync-permissions')->assertSuccessful();
        $this->assertTrue($role->permissions()->where('slug', 'geo.manage')->exists());
        $n = $role->permissions()->count();
        $this->artisan('ohon:sync-permissions')->assertSuccessful();
        $this->assertSame($n, $role->permissions()->count());
        $this->assertSame($role->id, RoleTemplates::ensure($o->id, 'admin')->id); // reuses the same role
    }
}
