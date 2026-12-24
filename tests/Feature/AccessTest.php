<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\AccessService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private function org(string $slug): Organization
    {
        return Organization::create(['name' => $slug, 'slug' => $slug]);
    }

    private function grant(User $user, Organization $org, ?Center $center, string $perm): void
    {
        $role = Role::create(['organization_id' => $org->id, 'name' => 'r', 'slug' => 'r-'.uniqid()]);
        $p = Permission::firstOrCreate(['slug' => $perm]);
        $role->permissions()->attach($p->id);
        Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'center_id' => $center?->id, 'role_id' => $role->id]);
    }

    public function test_permission_is_isolated_per_organization(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $user = User::factory()->create();
        $this->grant($user, $a, null, 'beneficiaries.view');

        $svc = new AccessService();
        $this->assertTrue($svc->can($user, $a->id, 'beneficiaries.view'));
        $this->assertFalse($svc->can($user, $b->id, 'beneficiaries.view'));
    }

    public function test_center_scoped_membership_only_applies_to_its_center(): void
    {
        $a = $this->org('a');
        $c1 = Center::create(['organization_id' => $a->id, 'name' => 'c1', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $a->id, 'name' => 'c2', 'code' => 'C2']);
        $user = User::factory()->create();
        $this->grant($user, $a, $c1, 'distribution.deliver');

        $svc = new AccessService();
        $this->assertTrue($svc->can($user, $a->id, 'distribution.deliver', $c1->id));
        $this->assertFalse($svc->can($user, $a->id, 'distribution.deliver', $c2->id));
    }

    public function test_center_code_unique_per_organization(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        Center::create(['organization_id' => $a->id, 'name' => 'x', 'code' => 'C1']);
        Center::create(['organization_id' => $b->id, 'name' => 'x', 'code' => 'C1']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        Center::create(['organization_id' => $a->id, 'name' => 'y', 'code' => 'C1']);
    }

    public function test_audit_log_is_written(): void
    {
        $a = $this->org('a');
        $log = (new AccessService())->audit(null, $a->id, 'test.action', 'Organization', $a->id, null, ['x' => 1]);
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'action' => 'test.action']);
    }
}
