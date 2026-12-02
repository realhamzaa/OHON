<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Models\AssignmentChange;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Distribution\Models\DistributionReceipt;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Distribution\Services\DistributionService;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DistributionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(Organization $o): User
    {
        $u = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'r', 'slug' => 'r'.uniqid()]);
        foreach (['campaigns.approve', 'campaigns.cancel', 'entitlements.close', 'assignments.reassign', 'assignments.reassign_after_approval'] as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role->id]);

        return $u;
    }

    /** Org, two centers (c1 default for the city), a household of 2 (head + wife) living in the city, campaign still preparing. */
    private function scene(): array
    {
        $o = Organization::create(['name' => 'a', 'slug' => 'a']);
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $c1 = Center::create(['organization_id' => $o->id, 'name' => 'c1', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $o->id, 'name' => 'c2', 'code' => 'C2']);
        $areas->mapCenter($city, $c1, true);
        $areas->mapCenter($city, $c2);

        $bs = new BeneficiaryService();
        $head = $bs->create($o->id, ['full_name' => 'Head', 'national_id' => '100']);
        $wife = $bs->create($o->id, ['full_name' => 'Wife', 'national_id' => '200']);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $hs->addMember($h, $head, true);
        $hs->addMember($h, $wife);
        $hs->changeAddress($h, $city, 'street');

        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $camp = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($camp, $type, 'household', 10, 5);
        $cs->transition($camp, 'preparing');
        (new EntitlementService())->generate($camp->fresh());

        return [$o, $camp->fresh(), $type, $c1, $c2, $head, $wife, $h];
    }

    private function activate($camp, User $admin): void
    {
        $cs = new CampaignService();
        $cs->transition($camp->fresh(), 'approved', $admin);
        $cs->transition($camp->fresh(), 'active');
    }

    public function test_generate_assigns_by_area_default_center_once(): void
    {
        [$o, $camp, , $c1] = $this->scene();
        $svc = new AssignmentService();
        $r = $svc->generate($camp);
        $this->assertSame(1, $r['assigned']);
        $this->assertSame([], $r['unassigned']);
        $this->assertSame($c1->id, DistributionAssignment::first()->center_id);
        $this->assertSame(0, $svc->generate($camp)['assigned']); // repeatable
        $this->assertSame(1, DistributionAssignment::count());
    }

    public function test_entitlement_without_address_is_reported_unassigned(): void
    {
        $o = Organization::create(['name' => 'a', 'slug' => 'a']);
        (new BeneficiaryService())->create($o->id, ['full_name' => 'X', 'national_id' => '1']);
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $camp = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($camp, $type, 'individual', 1);
        $cs->transition($camp, 'preparing');
        (new EntitlementService())->generate($camp->fresh());
        $r = (new AssignmentService())->generate($camp->fresh());
        $this->assertSame(0, $r['assigned']);
        $this->assertCount(1, $r['unassigned']);
    }

    public function test_reassign_needs_reason_permission_and_is_logged(): void
    {
        [$o, $camp, , $c1, $c2] = $this->scene();
        $svc = new AssignmentService();
        $svc->generate($camp);
        $a = DistributionAssignment::first();
        $admin = $this->admin($o);

        try {
            $svc->reassign($a, $c2, '', $admin);
            $this->fail('reason needed');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }
        try {
            $svc->reassign($a, $c2, 'closer', User::factory()->create());
            $this->fail('permission needed');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('permission', $e->errors());
        }

        $a = $svc->reassign($a, $c2, 'closer to home', $admin);
        $this->assertSame($c2->id, $a->center_id);
        $log = AssignmentChange::first();
        $this->assertSame($c1->id, $log->from_center_id);
        $this->assertSame('closer to home', $log->reason);
        $this->assertFalse($log->after_approval);
    }

    public function test_reassign_after_approval_needs_special_permission(): void
    {
        [$o, $camp, , , $c2] = $this->scene();
        $svc = new AssignmentService();
        $svc->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);

        // user with only the normal permission
        $u = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'x', 'slug' => 'x']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'assignments.reassign'])->id);
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role->id]);

        try {
            $svc->reassign(DistributionAssignment::first(), $c2, 'x', $u);
            $this->fail('special permission needed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('after_approval', $e->errors()['permission'][0]);
        }
        $svc->reassign(DistributionAssignment::first(), $c2, 'x', $admin);
        $this->assertTrue(AssignmentChange::first()->after_approval);
    }

    public function test_pos_lookup_shows_remaining_and_center(): void
    {
        [$o, $camp, $type, $c1, $c2] = $this->scene();
        (new AssignmentService())->generate($camp);
        $this->activate($camp, $this->admin($o));

        $r = (new DistributionService())->lookup($o->id, $camp, ' 200 ', $c1->id); // wife: same household
        $this->assertSame('Wife', $r['beneficiary']['name']);
        $this->assertSame('20.00', $r['entitlements'][0]['remaining'][$type->id]); // 10 + 5*2
        $this->assertTrue($r['entitlements'][0]['at_this_center']);
        $this->assertFalse((new DistributionService())->lookup($o->id, $camp, '200', $c2->id)['entitlements'][0]['at_this_center']);
        $this->assertNull((new DistributionService())->lookup($o->id, $camp, '999', $c1->id));
    }

    public function test_deliver_partial_by_head_then_blocks_reassignment(): void
    {
        [$o, $camp, $type, $c1, $c2] = $this->scene();
        $as = new AssignmentService();
        $as->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);
        $e = Entitlement::first();

        $receipt = (new DistributionService())->deliver($camp->fresh(), $e, $c1->id, [$type->id => 8], 'key-1', null, $admin);
        $this->assertFalse($receipt->is_proxy);
        $this->assertSame('Head', $receipt->recipient_name);
        $this->assertSame('partial', $e->fresh()->status);

        $this->expectException(ValidationException::class);
        $as->reassign(DistributionAssignment::first(), $c2, 'move', $admin);
    }

    public function test_same_request_key_never_delivers_twice(): void
    {
        [$o, $camp, $type, $c1] = $this->scene();
        (new AssignmentService())->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);
        $e = Entitlement::first();
        $svc = new DistributionService();

        $r1 = $svc->deliver($camp->fresh(), $e, $c1->id, [$type->id => 8], 'same', null, $admin);
        $r2 = $svc->deliver($camp->fresh(), $e, $c1->id, [$type->id => 8], 'same', null, $admin);

        $this->assertSame($r1->id, $r2->id);
        $this->assertSame(1, DistributionReceipt::count());
        $this->assertSame('12.00', (new EntitlementService())->remaining($e)[$type->id]);
    }

    public function test_wrong_center_is_rejected(): void
    {
        [$o, $camp, $type, , $c2] = $this->scene();
        (new AssignmentService())->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);
        $this->expectException(ValidationException::class);
        (new DistributionService())->deliver($camp->fresh(), Entitlement::first(), $c2->id, [$type->id => 1], 'k', null, $admin);
    }

    public function test_proxy_recipient_needs_name_and_national_id_and_is_recorded(): void
    {
        [$o, $camp, $type, $c1] = $this->scene();
        (new AssignmentService())->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);
        $e = Entitlement::first();
        $svc = new DistributionService();

        try {
            $svc->deliver($camp->fresh(), $e, $c1->id, [$type->id => 1], 'k1', ['name' => 'Neighbor', 'national_id' => ''], $admin);
            $this->fail('national id required');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('recipient', $ex->errors());
        }
        $this->assertSame(0, DistributionReceipt::count()); // failed attempt left nothing behind

        $r = $svc->deliver($camp->fresh(), $e, $c1->id, [$type->id => 1], 'k2', ['name' => 'Neighbor', 'national_id' => '777'], $admin);
        $this->assertTrue($r->is_proxy);
        $this->assertSame('777', $r->recipient_national_id);
    }

    public function test_over_delivery_leaves_no_receipt(): void
    {
        [$o, $camp, $type, $c1] = $this->scene();
        (new AssignmentService())->generate($camp);
        $admin = $this->admin($o);
        $this->activate($camp, $admin);
        try {
            (new DistributionService())->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 999], 'k', null, $admin);
            $this->fail('over delivery');
        } catch (ValidationException $e) {
            $this->assertSame(0, DistributionReceipt::count());
        }
    }
}
