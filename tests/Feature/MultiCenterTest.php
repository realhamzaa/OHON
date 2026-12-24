<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiCenterTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private Center $ca;
    private Center $cb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'mc', 'slug' => 'mc']);
        $this->ca = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز ألف', 'code' => 'MA']);
        $this->cb = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز باء', 'code' => 'MB']);
    }

    private function member(string $template, ?Center $center, ?User $u = null, ?Organization $org = null): User
    {
        $org ??= $this->org;
        $u ??= User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $org->id, 'center_id' => $center?->id, 'role_id' => RoleTemplates::ensure($org->id, $template)->id]);

        return $u;
    }

    public function test_manager_of_two_centers_can_switch_and_sees_only_the_chosen_one(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $this->member('center_manager', $this->cb, $u);
        $mb = Membership::where('user_id', $u->id)->where('center_id', $this->cb->id)->first();

        $this->actingAs($u)->get('/center')->assertOk()->assertSee('مركز ألف');
        $this->actingAs($u)->post('/center/switch', ['membership_id' => $mb->id])->assertRedirect('/center');
        $this->actingAs($u)->get('/center')->assertOk()->assertSee('مركز باء');
    }

    public function test_cannot_switch_to_a_membership_that_is_not_yours(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $other = $this->member('center_manager', $this->cb);
        $theirs = Membership::where('user_id', $other->id)->first();

        $this->actingAs($u)->post('/center/switch', ['membership_id' => $theirs->id])->assertForbidden();
    }

    public function test_manager_cannot_grant_a_role_with_permissions_they_do_not_hold(): void
    {
        $u = $this->member('center_manager', $this->ca);
        // A role that carries a permission the manager does not have.
        $role = Role::create(['organization_id' => $this->org->id, 'name' => 'قوي', 'slug' => 'strong']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'backups.restore'])->id);

        $this->assertFalse(app(\App\Modules\Access\Services\AccessService::class)->canGrantRole($u, $this->org->id, $this->ca->id, $role));
    }

    public function test_new_staff_gets_the_chosen_allowed_role_in_my_center_only(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $area=app(\App\Modules\Geo\Services\AreaService::class)->create($this->org->id,'city','Fixture City','STAFF-GEO');
        $this->actingAs($u)->post('/center/staff', ['national_id'=>'000000813','mobile'=>'0591234567','date_of_birth'=>'1990-01-01','gender'=>'male','geo_path'=>[$area->id],'address_line'=>'Fixture address','name' => 'موظف', 'email' => 'e1@x.test', 'password' => 'Secret-123', 'role' => 'distribution_clerk'])->assertSessionHasNoErrors();
        $new = User::where('email', 'e1@x.test')->first();
        $m = Membership::where('user_id', $new->id)->first();
        $this->assertSame($this->ca->id, $m->center_id);

        $this->actingAs($u)->post('/center/staff', ['name' => 'موظف2', 'email' => 'e2@x.test', 'password' => 'Secret-123', 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->assertNull(User::where('email', 'e2@x.test')->first());
    }

    public function test_add_existing_employee_of_same_org_but_not_of_another_org(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $emp = $this->member('distribution_clerk', $this->cb);
        $emp->forceFill(['username' => 'emp.one'])->save();

        $this->actingAs($u)->post('/center/staff/existing', ['login' => 'emp.one', 'role' => 'distribution_clerk'])->assertSessionHasNoErrors();
        $this->assertTrue(Membership::where('user_id', $emp->id)->where('center_id', $this->ca->id)->exists());

        $org2 = Organization::create(['name' => 'o2', 'slug' => 'o2']);
        $c2 = Center::create(['organization_id' => $org2->id, 'name' => 'غريب', 'code' => 'ZZ']);
        $stranger = $this->member('distribution_clerk', $c2, null, $org2);
        $stranger->forceFill(['username' => 'stranger'])->save();
        $this->actingAs($u)->post('/center/staff/existing', ['login' => 'stranger', 'role' => 'distribution_clerk'])->assertSessionHasErrors('login');
        $this->assertFalse(Membership::where('user_id', $stranger->id)->where('center_id', $this->ca->id)->exists());
    }

    public function test_deactivating_affects_only_this_centers_membership(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $emp = $this->member('distribution_clerk', $this->ca);
        $this->member('distribution_clerk', $this->cb, $emp);

        $this->actingAs($u)->post("/center/staff/{$emp->id}/status/off")->assertRedirect();
        $this->assertFalse((bool) Membership::where('user_id', $emp->id)->where('center_id', $this->ca->id)->value('is_active'));
        $this->assertTrue((bool) Membership::where('user_id', $emp->id)->where('center_id', $this->cb->id)->value('is_active'));
        // account-wide password reset is refused because the account works elsewhere too
        $this->actingAs($u)->post("/center/staff/{$emp->id}/password", ['password' => 'Secret-123'])->assertForbidden();
    }

    public function test_manager_cannot_touch_staff_of_another_center(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $other = $this->member('distribution_clerk', $this->cb);
        $this->actingAs($u)->post("/center/staff/{$other->id}/status/off")->assertNotFound();
    }

    public function test_settings_and_activity_are_recorded_with_the_real_employee(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $this->actingAs($u)->put('/center/settings', ['phone' => '0599', 'operating_hours' => '8-14', 'notes' => 'ok'])->assertSessionHasNoErrors();
        $this->assertSame('8-14', $this->ca->fresh()->operating_hours);
        $this->assertSame(null, $this->cb->fresh()->operating_hours);

        $this->actingAs($u)->get('/center/activity')->assertOk()->assertSee('تعديل إعدادات المركز')->assertSee($u->name);

        $other = $this->member('center_manager', $this->cb);
        $this->actingAs($other)->get('/center/activity')->assertOk()->assertDontSee('تعديل إعدادات المركز');
    }

    public function test_organization_cannot_be_switched(): void
    {
        $u = $this->member('admin', null);
        $org2 = Organization::create(['name' => 'o2', 'slug' => 'o2b']);
        $this->member('admin', null, $u, $org2);
        $stranger = Organization::create(['name' => 'o3', 'slug' => 'o3']);

        $this->actingAs($u)->post('/org', ['organization_id' => $org2->id])->assertStatus(405);
        $this->assertNull(session('current_org_id'));
        $this->post('/org', ['organization_id' => $stranger->id])->assertStatus(405);
        $this->get('/admin')->assertOk();
    }

    public function test_warehouse_access_fails_closed(): void
    {
        $keeper = $this->member('inventory_keeper', null);
        $wid = (string) Str::uuid();
        DB::table('warehouses')->insert(['id' => $wid, 'organization_id' => $this->org->id, 'name' => 'W', 'code' => 'W1', 'created_at' => now(), 'updated_at' => now()]);
        $inv = app(\App\Modules\Inventory\Services\InventoryService::class);

        $this->assertSame([], $inv->accessibleWarehouseIds($this->org->id, $keeper)); // not assigned, no all-warehouses permission

        DB::table('warehouse_users')->insert(['warehouse_id' => $wid, 'user_id' => $keeper->id]);
        $this->assertSame([$wid], $inv->accessibleWarehouseIds($this->org->id, $keeper));

        $admin = $this->member('admin', null);
        $this->assertContains($wid, $inv->accessibleWarehouseIds($this->org->id, $admin));
    }
}
