<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccountService;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Models\DistributionReceipt;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthPosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['password' => 'secret-pass-1']);
    }

    public function test_login_success_and_failure_are_recorded(): void
    {
        $u = $this->user();
        $this->post('/login', ['login' => 'wrong@example.com', 'password' => 'x'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => $u->email, 'password' => 'nope'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => $u->email, 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));

        $this->assertSame(2, DB::table('login_attempts')->where('successful', false)->count());
        $this->assertSame(1, DB::table('login_attempts')->where('successful', true)->count());
        $this->assertNotNull($u->fresh()->last_login_at);
    }

    public function test_login_with_username_or_email(): void
    {
        $u = $this->user(['username' => 'hamza.w']);
        $this->post('/login', ['login' => '  Hamza.W ', 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));
        $this->post('/logout');
        $this->post('/login', ['login' => strtoupper($u->email), 'password' => 'secret-pass-1'])->assertRedirect(route('pos.select'));
        $this->post('/logout');
        $this->post('/login', ['login' => 'hamza.w', 'password' => 'bad'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => 'nobody', 'password' => 'secret-pass-1'])->assertSessionHasErrors('login');
    }

    public function test_username_is_unique(): void
    {
        $this->user(['username' => 'same']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->user(['username' => 'same']);
    }

    public function test_inactive_user_cannot_log_in_and_is_kicked_out(): void
    {
        $u = $this->user(['is_active' => false]);
        $this->post('/login', ['login' => $u->email, 'password' => 'secret-pass-1'])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->actingAs($u)->get('/pos')->assertRedirect(route('login'));
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        $u = $this->user(['must_change_password' => true]);
        $this->actingAs($u)->get('/pos')->assertRedirect(route('password.change'));
        $this->actingAs($u)->get('/password/change')->assertOk();

        $this->actingAs($u)->put('/password/change', [
            'current_password' => 'secret-pass-1', 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2',
        ])->assertRedirect(route('pos.select'));
        $this->assertFalse($u->fresh()->must_change_password);
        $this->actingAs($u->fresh())->get('/pos')->assertOk();
    }

    public function test_deactivation_ends_all_sessions_and_keeps_the_user(): void
    {
        $u = $this->user();
        foreach (['s1', 's2'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        }
        $svc = new AccountService();
        $svc->deactivate($u);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        $this->assertFalse($u->fresh()->is_active);
        $svc->reactivate($u);
        $this->assertTrue($u->fresh()->is_active);
    }

    public function test_terminate_other_sessions_keeps_current(): void
    {
        $u = $this->user();
        foreach (['s1', 's2', 's3'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => 'x', 'last_activity' => time()]);
        }
        $this->assertSame(2, (new AccountService())->terminateSessions($u, 's1'));
        $this->assertSame(['s1'], DB::table('sessions')->where('user_id', $u->id)->pluck('id')->all());
    }

    /** Active campaign, one household (head 100, wife 200) of 2 assigned to center c1; user with deliver permission at c1. */
    private function pos(): array
    {
        $o = Organization::create(['name' => 'a', 'slug' => 'a']);
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $c1 = Center::create(['organization_id' => $o->id, 'name' => 'Alpha Center', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $o->id, 'name' => 'Beta Center', 'code' => 'C2']);
        $areas->mapCenter($city, $c1, true);

        $bs = new BeneficiaryService();
        $head = $bs->create($o->id, ['full_name' => 'Head', 'national_id' => '100']);
        $wife = $bs->create($o->id, ['full_name' => 'Wife', 'national_id' => '200']);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $hs->addMember($h, $head, true);
        $hs->addMember($h, $wife);
        $hs->changeAddress($h, $city, 'street');

        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD', 'parcel');
        $camp = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($camp, $type, 'household', 10, 5);
        $cs->transition($camp, 'preparing');
        (new EntitlementService())->generate($camp->fresh());
        (new AssignmentService())->generate($camp->fresh());

        $admin = $this->member($o, null, ['campaigns.approve']);
        $cs->transition($camp->fresh(), 'approved', $admin);
        $cs->transition($camp->fresh(), 'active');

        $clerk = $this->member($o, $c1, ['distribution.deliver']);

        return [$o, $camp->fresh(), $type, $c1, $c2, $clerk];
    }

    private function member(Organization $o, ?Center $center, array $perms): User
    {
        $u = $this->user();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'r', 'slug' => 'r'.uniqid()]);
        foreach ($perms as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'center_id' => $center?->id, 'role_id' => $role->id]);

        return $u;
    }

    public function test_pos_requires_permission_at_that_center(): void
    {
        [$o, $camp, , $c1, $c2, $clerk] = $this->pos();
        $this->actingAs($clerk)->get("/pos/{$camp->id}/{$c1->id}")->assertOk();
        $this->actingAs($clerk)->get("/pos/{$camp->id}/{$c2->id}")->assertForbidden(); // membership is limited to c1
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c2->id}/lookup", ['national_id' => '100'])->assertForbidden();

        $outsider = $this->user();
        $this->actingAs($outsider)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '100'])->assertForbidden();
    }

    public function test_selector_lists_only_permitted_centers(): void
    {
        [$o, $camp, , $c1, $c2, $clerk] = $this->pos();
        $this->actingAs($clerk)->get('/pos')->assertOk()->assertSee('Alpha Center')->assertDontSee('Beta Center');
    }

    public function test_lookup_returns_identity_and_remaining(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $r = $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '200']);
        $r->assertOk()->assertJsonPath('beneficiary.name', 'Wife')->assertJsonPath('entitlements.0.items.0.remaining', '20.00')
            ->assertJsonPath('entitlements.0.at_this_center', true);

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/lookup", ['national_id' => '999'])->assertNotFound();
    }

    public function test_deliver_partial_and_duplicate_press_is_idempotent(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $e = Entitlement::first();
        $body = ['entitlement_id' => $e->id, 'request_key' => 'press-1', 'quantities' => [$type->id => 8]];

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", $body)
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('recipient', 'Head');
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", $body)->assertOk();

        $this->assertSame(1, DistributionReceipt::count());
        $this->assertSame('12.00', (new EntitlementService())->remaining($e)[$type->id]);
    }

    public function test_deliver_errors_are_422_and_leave_nothing(): void
    {
        [$o, $camp, $type, $c1, , $clerk] = $this->pos();
        $e = Entitlement::first();

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k', 'quantities' => [$type->id => 999]])
            ->assertStatus(422);
        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k2', 'quantities' => [$type->id => 1], 'recipient' => ['name' => 'Neighbor', 'national_id' => '']])
            ->assertStatus(422);
        $this->assertSame(0, DistributionReceipt::count());

        $this->actingAs($clerk)->postJson("/pos/{$camp->id}/{$c1->id}/deliver", ['entitlement_id' => $e->id, 'request_key' => 'k3', 'quantities' => [$type->id => 1], 'recipient' => ['name' => 'Neighbor', 'national_id' => '777']])
            ->assertOk()->assertJsonPath('recipient', 'Neighbor');
        $this->assertTrue(DistributionReceipt::first()->is_proxy);
    }
}
