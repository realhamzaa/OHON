<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrgContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function org(string $slug, string $person): Organization
    {
        $o = Organization::create(['name' => $slug, 'slug' => $slug]);
        Beneficiary::create(['organization_id' => $o->id, 'full_name' => $person, 'national_id' => '9' . random_int(10000000, 99999999), 'beneficiary_number' => strtoupper($slug) . '-1', 'is_active' => true]);

        return $o;
    }

    private function join(User $u, Organization $o, string $template = 'admin', ?Center $center = null): void
    {
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'center_id' => $center?->id, 'role_id' => RoleTemplates::ensure($o->id, $template)->id]);
    }

    public function test_user_with_one_organization_needs_no_choice(): void
    {
        $o = $this->org('one', 'شخص الأولى');
        $u = User::factory()->create();
        $this->join($u, $o);
        config(['ohon.organization_id' => null]);
        $this->actingAs($u)->get('/admin/beneficiaries')->assertOk()->assertSee('شخص الأولى');
    }

    public function test_extra_organization_requires_explicit_configuration_and_cannot_be_selected(): void
    {
        $canonical = $this->org('main', 'Canonical record');
        $legacy = $this->org('legacy', 'Legacy record');
        $user = User::factory()->create();
        $this->join($user, $canonical);
        $this->join($user, $legacy);

        config(['ohon.organization_id' => null]);
        $this->actingAs($user)->get('/admin/beneficiaries')->assertStatus(503);

        config(['ohon.organization_id' => $canonical->id]);
        $this->withSession(['current_org_id' => $legacy->id])->get('/admin/beneficiaries')
            ->assertOk()->assertSee('Canonical record')->assertDontSee('Legacy record');
        $this->get('/org')->assertRedirect('/admin');
        $this->post('/org', ['organization_id' => $legacy->id])->assertStatus(405);
        $this->assertDatabaseCount('organizations', 2);
    }

    public function test_a_forged_session_value_for_a_foreign_organization_is_ignored(): void
    {
        $o1 = $this->org('one', 'شخص الأولى');
        $o2 = $this->org('two', 'شخص الثانية');
        $u = User::factory()->create();
        $this->join($u, $o1);
        $this->actingAs($u)->withSession(['current_org_id' => $o2->id])->get('/admin/beneficiaries')->assertOk()->assertSee('شخص الأولى')->assertDontSee('شخص الثانية');
    }

    public function test_center_limited_membership_does_not_give_admin_access_in_that_organization(): void
    {
        $o1 = $this->org('one', 'شخص الأولى');
        $o2 = $this->org('two', 'شخص الثانية');
        $c2 = Center::create(['organization_id' => $o2->id, 'name' => 'C2', 'code' => 'C2']);
        $u = User::factory()->create();
        $this->join($u, $o1);
        $this->join($u, $o2, 'distribution_clerk', $c2);

        $this->actingAs($u)->post('/org', ['organization_id' => $o2->id])->assertStatus(405);
        $this->actingAs($u)->get('/admin/beneficiaries')->assertOk()->assertDontSee('شخص الثانية');
    }

    public function test_other_organizations_records_are_not_reachable_by_id(): void
    {
        $o1 = $this->org('one', 'شخص الأولى');
        $o2 = $this->org('two', 'شخص الثانية');
        $u = User::factory()->create();
        $this->join($u, $o1);
        $theirs = Beneficiary::where('organization_id', $o2->id)->firstOrFail();
        $this->actingAs($u)->get("/admin/beneficiaries/{$theirs->id}")->assertNotFound();
        $this->actingAs($u)->get("/admin/beneficiaries/{$theirs->id}/edit")->assertNotFound();
    }

    public function test_user_without_any_membership_gets_nothing(): void
    {
        $this->org('one', 'شخص الأولى');
        $u = User::factory()->create();
        $this->actingAs($u)->get('/admin/beneficiaries')->assertForbidden();
        $this->actingAs($u)->get('/org')->assertForbidden();
    }

    public function test_login_clears_a_previous_organization_choice(): void
    {
        $o1 = $this->org('one', 'شخص الأولى');
        $u = User::factory()->create();
        $this->join($u, $o1);
        $this->withSession(['current_org_id' => 'leftover'])->post('/login', ['login' => $u->email, 'password' => 'password']);
        $this->assertNull(session('current_org_id'));
    }

    public function test_setup_creates_exactly_one_organization_and_rejects_a_second(): void
    {
        $this->artisan('ohon:setup', ['email' => 'initial@example.test'])
            ->expectsQuestion('Temporary password (min 8 characters)', 'test-password')
            ->assertSuccessful();
        $this->artisan('ohon:setup', ['email' => 'second@example.test'])->assertFailed();
        $this->assertDatabaseCount('organizations', 1);
        $this->assertDatabaseCount('centers', 1);
    }
}
