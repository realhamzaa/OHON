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

class RecipientRuleTest extends TestCase
{
    use RefreshDatabase;

    private function rrAdmin(Organization $o): User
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
    private function rrScene(): array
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

    private function rrActivate($camp, User $admin): void
    {
        $cs = new CampaignService();
        $cs->transition($camp->fresh(), 'approved', $admin);
        $cs->transition($camp->fresh(), 'active');
    }

    private function rrReady(): array
    {
        [$o, $camp, $type, $c1, $c2, $head, $wife] = $this->rrScene();
        (new AssignmentService())->generate($camp);
        $admin = $this->rrAdmin($o);
        $this->rrActivate($camp, $admin);

        return [$o, $camp, $type, $c1, $c2, $admin, $head, $wife];
    }

    public function test_head_collects_normally_without_recipient_details(): void
    {
        [, $camp, $type, $c1, , $admin] = $this->rrReady();
        $r = (new DistributionService())->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 2], 'rr-1', null, $admin);
        $this->assertFalse($r->is_proxy);
        $this->assertSame('Head', $r->recipient_name);
        $this->assertSame('100', $r->recipient_national_id);
        $this->assertSame($admin->id, $r->recorded_by);
        $this->assertSame($c1->id, $r->center_id);
    }

    public function test_another_member_collecting_is_recorded_as_entered_not_as_the_head(): void
    {
        [, $camp, $type, $c1, , $admin] = $this->rrReady();
        $r = (new DistributionService())->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 2], 'rr-2', ['name' => 'Wife', 'national_id' => '200'], $admin);
        $this->assertTrue($r->is_proxy);
        $this->assertSame('Wife', $r->recipient_name);
        $this->assertSame('200', $r->recipient_national_id);
    }

    public function test_different_recipient_without_details_is_refused_and_leaves_nothing(): void
    {
        [, $camp, $type, $c1, , $admin] = $this->rrReady();
        $svc = new DistributionService();
        foreach ([['name' => 'Wife', 'national_id' => ''], ['name' => '', 'national_id' => '200']] as $i => $who) {
            try {
                $svc->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 1], 'rr-miss-' . $i, $who, $admin);
                $this->fail('details are required for another recipient');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('recipient', $e->errors());
            }
        }
        $this->assertSame(0, DistributionReceipt::count());
        $this->assertSame('open', Entitlement::first()->status);
    }

    public function test_history_keeps_the_recipient_as_it_was_when_names_change_later(): void
    {
        [, $camp, $type, $c1, , $admin, $head] = $this->rrReady();
        (new DistributionService())->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 1], 'rr-h', null, $admin);
        $head->forceFill(['full_name' => 'Head Renamed', 'national_id' => '101'])->save();
        $receipt = DistributionReceipt::firstOrFail();
        $this->assertSame('Head', $receipt->recipient_name);
        $this->assertSame('100', $receipt->recipient_national_id);
    }

    public function test_same_request_key_for_another_center_or_delivery_is_rejected(): void
    {
        [, $camp, $type, $c1, $c2, $admin] = $this->rrReady();
        $svc = new DistributionService();
        $first = $svc->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 1], 'rr-key', null, $admin);
        $again = $svc->deliver($camp->fresh(), Entitlement::first(), $c1->id, [$type->id => 1], 'rr-key', null, $admin);
        $this->assertSame($first->id, $again->id); // a real repeat
        $this->assertSame(1, DistributionReceipt::count());

        $this->expectException(ValidationException::class); // same key, other center: not a repeat
        $svc->deliver($camp->fresh(), Entitlement::first(), $c2->id, [$type->id => 1], 'rr-key', null, $admin);
    }
}
