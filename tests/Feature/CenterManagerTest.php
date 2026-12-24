<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CenterManagerTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private Center $ca;
    private Center $cb;
    private User $admin;
    private User $mgrA;
    private User $mgrB;
    private Campaign $campA;
    private Campaign $campB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');

        $this->org = Organization::create(['name' => 'cm', 'slug' => 'cm']);
        $this->ca = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز ألف', 'code' => 'CA']);
        $this->cb = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز باء', 'code' => 'CB']);
        $this->admin = $this->cmMember('admin', null);
        $this->mgrA = $this->cmMember('center_manager', $this->ca);
        $this->mgrB = $this->cmMember('center_manager', $this->cb);

        $this->campA = Campaign::create(['organization_id' => $this->org->id, 'name' => 'حملة ألف', 'code' => 'KA', 'status' => 'active']);
        $this->campB = Campaign::create(['organization_id' => $this->org->id, 'name' => 'حملة باء', 'code' => 'KB', 'status' => 'active']);
        $this->cmAssign($this->campA, $this->ca, 'أحمد ألف', '111000111');
        $this->cmAssign($this->campB, $this->cb, 'سامي باء', '222000222');
    }

    private function cmMember(string $template, ?Center $center): User
    {
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $this->org->id, 'center_id' => $center?->id, 'role_id' => RoleTemplates::ensure($this->org->id, $template)->id]);

        return $u;
    }

    private function cmAssign(Campaign $camp, Center $center, string $name, string $nid): void
    {
        $b = Beneficiary::create(['organization_id' => $this->org->id, 'full_name' => $name, 'national_id' => $nid, 'beneficiary_number' => 'N-' . $nid, 'is_active' => true]);
        $e = (string) Str::uuid();
        $now = now();
        DB::table('entitlements')->insert(['id' => $e, 'organization_id' => $this->org->id, 'campaign_id' => $camp->id, 'beneficiary_id' => $b->id, 'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('distribution_assignments')->insert(['id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'campaign_id' => $camp->id, 'entitlement_id' => $e, 'center_id' => $center->id, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('distribution_receipts')->insert(['id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'campaign_id' => $camp->id, 'entitlement_id' => $e, 'center_id' => $center->id,
            'recipient_name' => $name, 'recipient_national_id' => $nid, 'request_key' => 'k-' . $nid, 'created_at' => $now]);
    }

    public function test_role_has_only_center_permissions(): void
    {
        $role = RoleTemplates::ensure($this->org->id, 'center_manager');
        $this->assertEqualsCanonicalizing(['center.manage', 'distribution.deliver'], $role->permissions()->pluck('slug')->all());
    }

    public function test_manager_lands_on_center_home_and_is_kept_out_of_admin(): void
    {
        $this->actingAs($this->mgrA)->get('/admin')->assertRedirect(route('center.home'));
        $this->actingAs($this->mgrA)->get('/admin/users')->assertRedirect(route('center.home'));
        $this->actingAs($this->mgrA)->post('/admin/users', ['name' => 'x'])->assertForbidden();
        $this->actingAs($this->mgrA)->get('/center')->assertOk()->assertSee('مركز ألف');
    }

    public function test_login_goes_to_center_home(): void
    {
        $this->post('/login', ['login' => $this->mgrA->email, 'password' => 'password'])->assertRedirect(route('center.home'));
    }

    public function test_home_shows_only_own_center(): void
    {
        $this->actingAs($this->mgrA)->get('/center')->assertOk()->assertSee('حملة ألف')->assertDontSee('حملة باء')->assertSee('أحمد ألف')->assertDontSee('سامي باء');
        $this->actingAs($this->mgrB)->get('/center')->assertOk()->assertSee('حملة باء')->assertDontSee('حملة ألف');
    }

    public function test_beneficiaries_list_search_and_csv_are_limited_to_the_center(): void
    {
        $this->actingAs($this->mgrA)->get('/center/beneficiaries')->assertOk()->assertSee('أحمد ألف')->assertDontSee('سامي باء');
        $this->actingAs($this->mgrA)->get('/center/beneficiaries?q=222000222')->assertOk()->assertDontSee('سامي باء');
        $csv = $this->actingAs($this->mgrA)->get('/center/beneficiaries?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('111000111', $csv->getContent());
        $this->assertStringNotContainsString('222000222', $csv->getContent());
        // an id sent in the URL changes nothing: the center always comes from the account
        $this->actingAs($this->mgrA)->get('/center/beneficiaries?center_id=' . $this->cb->id)->assertDontSee('سامي باء');
    }

    public function test_receipts_csv_is_limited_to_the_center(): void
    {
        $r = $this->actingAs($this->mgrA)->get('/center/receipts.csv');
        $r->assertOk();
        $this->assertStringContainsString('111000111', $r->getContent());
        $this->assertStringNotContainsString('222000222', $r->getContent());
    }

    public function test_stock_shows_only_the_center_warehouse(): void
    {
        $now = now();
        $wa = (string) Str::uuid();
        $wb = (string) Str::uuid();
        DB::table('warehouses')->insert([
            ['id' => $wa, 'organization_id' => $this->org->id, 'center_id' => $this->ca->id, 'name' => 'W-A', 'code' => 'WA', 'created_at' => $now, 'updated_at' => $now],
            ['id' => $wb, 'organization_id' => $this->org->id, 'center_id' => $this->cb->id, 'name' => 'W-B', 'code' => 'WB', 'created_at' => $now, 'updated_at' => $now],
        ]);
        $ia = (string) Str::uuid();
        $ib = (string) Str::uuid();
        DB::table('stock_items')->insert([
            ['id' => $ia, 'organization_id' => $this->org->id, 'name' => 'طحين ألف', 'code' => 'FA', 'created_at' => $now, 'updated_at' => $now],
            ['id' => $ib, 'organization_id' => $this->org->id, 'name' => 'أرز باء', 'code' => 'RB', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('stock_batches')->insert([
            ['id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'warehouse_id' => $wa, 'stock_item_id' => $ia, 'batch_no' => '1', 'quantity' => 40, 'created_at' => $now, 'updated_at' => $now],
            ['id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'warehouse_id' => $wb, 'stock_item_id' => $ib, 'batch_no' => '1', 'quantity' => 70, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->actingAs($this->mgrA)->get('/center/stock')->assertOk()->assertSee('طحين ألف')->assertDontSee('أرز باء');
    }

    public function test_manager_creates_clerks_only_for_own_center_and_cannot_choose_role(): void
    {
        $area=app(\App\Modules\Geo\Services\AreaService::class)->create($this->org->id,'city','Fixture City','STAFF-GEO');
        $this->actingAs($this->mgrA)->post('/center/staff', [
            'national_id'=>'000000811','mobile'=>'0591234567','date_of_birth'=>'1990-01-01','gender'=>'male','geo_path'=>[$area->id],'address_line'=>'Fixture address',
            'name' => 'Clerk New', 'email' => 'new-clerk@example.com', 'password' => 'temp-pass-123',
            'template' => 'admin', 'center_id' => $this->cb->id, 'role_id' => 'x',
        ])->assertSessionHasNoErrors();
        $u = User::where('email', 'new-clerk@example.com')->firstOrFail();
        $m = Membership::where('user_id', $u->id)->firstOrFail();
        $this->assertSame($this->ca->id, $m->center_id);
        $this->assertSame('distribution_clerk', $m->role->slug);
        $this->assertTrue((bool) $u->must_change_password);
    }

    public function test_manager_cannot_touch_other_centers_staff_or_managers(): void
    {
        $clerkB = $this->cmMember('distribution_clerk', $this->cb);
        $this->actingAs($this->mgrA)->post("/center/staff/{$clerkB->id}/status/off")->assertNotFound();
        $this->actingAs($this->mgrA)->post("/center/staff/{$clerkB->id}/password", ['password' => 'hacked-pass-1'])->assertNotFound();
        $this->assertTrue((bool) Membership::where('user_id', $clerkB->id)->first()->is_active);

        $this->actingAs($this->mgrA)->post("/center/staff/{$this->mgrA->id}/status/off")->assertNotFound(); // not himself
        $this->actingAs($this->mgrA)->post("/center/staff/{$this->admin->id}/password", ['password' => 'hacked-pass-1'])->assertNotFound();

        $clerkA = $this->cmMember('distribution_clerk', $this->ca);
        $this->actingAs($this->mgrA)->post("/center/staff/{$clerkA->id}/status/off")->assertSessionHasNoErrors();
        $this->assertFalse((bool) Membership::where('user_id', $clerkA->id)->first()->is_active);
        $this->actingAs($this->mgrA)->post("/center/staff/{$clerkA->id}/password", ['password' => 'new-temp-pass1'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $clerkA->fresh()->must_change_password);
    }

    public function test_clerk_with_another_membership_is_not_managed_by_center_manager(): void
    {
        $clerk = $this->cmMember('distribution_clerk', $this->ca);
        Membership::create(['user_id' => $clerk->id, 'organization_id' => $this->org->id, 'center_id' => $this->cb->id, 'role_id' => RoleTemplates::ensure($this->org->id, 'distribution_clerk')->id]);
        $this->actingAs($this->mgrA)->post("/center/staff/{$clerk->id}/password", ['password' => 'hacked-pass-1'])->assertForbidden();
    }

    public function test_staff_list_shows_only_own_center(): void
    {
        $this->cmMember('distribution_clerk', $this->cb)->forceFill(['name' => 'موظف باء'])->save();
        $this->actingAs($this->mgrA)->get('/center/staff')->assertOk()->assertDontSee('موظف باء');
    }

    public function test_pos_is_limited_to_own_center(): void
    {
        $this->actingAs($this->mgrA)->get("/pos/{$this->campA->id}/{$this->ca->id}")->assertOk();
        $this->actingAs($this->mgrA)->get("/pos/{$this->campB->id}/{$this->cb->id}")->assertForbidden();
    }

    public function test_clerks_and_org_admins_do_not_get_center_pages(): void
    {
        $this->get('/center')->assertRedirect(route('login')); // guest, before any actingAs
        $clerk = $this->cmMember('distribution_clerk', $this->ca);
        $this->actingAs($clerk)->get('/center')->assertForbidden();
        $this->actingAs($this->admin)->get('/center')->assertForbidden(); // an org admin has no single center
    }

    public function test_admin_must_give_a_center_to_a_center_manager(): void
    {
        $area=app(\App\Modules\Geo\Services\AreaService::class)->create($this->org->id,'city','Fixture City','STAFF-GEO');
        $base = ['national_id'=>'000000812','mobile'=>'0591234567','date_of_birth'=>'1990-01-01','gender'=>'male','geo_path'=>[$area->id],'address_line'=>'Fixture address','name' => 'M', 'email' => 'm@example.com', 'template' => 'center_manager', 'password' => 'temp-pass-123'];
        $this->actingAs($this->admin)->post('/admin/users', $base)->assertSessionHasErrors('center_id');
        $this->actingAs($this->admin)->post('/admin/users', $base + ['center_id' => $this->ca->id])->assertSessionHasNoErrors();
        $this->assertSame($this->ca->id, Membership::where('user_id', User::where('email', 'm@example.com')->value('id'))->value('center_id'));
    }
}
