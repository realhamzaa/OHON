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
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private function org(string $s = 'a'): Organization
    {
        return Organization::create(['name' => $s, 'slug' => $s]);
    }

    private function userWith(Organization $o, array $perms): User
    {
        $u = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => 'r', 'slug' => 'r'.uniqid()]);
        foreach ($perms as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role->id]);

        return $u;
    }

    private function ben(Organization $o, string $nid)
    {
        return (new BeneficiaryService())->create($o->id, ['full_name' => 'N'.$nid, 'national_id' => $nid]);
    }

    /** Active campaign with one household aid item: base 10 + 5 per member. Household of 3. */
    private function setup3(): array
    {
        $o = $this->org();
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD', 'parcel');
        $c = $cs->create($o->id, 'Winter', 'W1');
        $cs->setAidItem($c, $type, 'household', 10, 5);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $bs = [$this->ben($o, '1'), $this->ben($o, '2'), $this->ben($o, '3')];
        foreach ($bs as $i => $b) {
            $hs->addMember($h, $b, $i === 0);
        }
        $admin = $this->userWith($o, ['campaigns.approve', 'campaigns.cancel', 'entitlements.close']);
        $cs->transition($c, 'preparing');
        (new EntitlementService())->generate($c->fresh());
        $cs->transition($c->fresh(), 'approved', $admin);
        $cs->transition($c->fresh(), 'active');

        return [$o, $c->fresh(), $type, $admin, $bs];
    }

    public function test_household_entitlement_by_member_count(): void
    {
        [$o, $c, $type] = $this->setup3();
        $e = Entitlement::where('campaign_id', $c->id)->firstOrFail();
        $this->assertSame(3, $e->member_count);
        $this->assertSame('25.00', (string) $e->items()->first()->entitled_quantity); // 10 + 5*3
        $this->assertSame(1, Entitlement::where('campaign_id', $c->id)->count()); // one per household
    }

    public function test_generate_is_repeatable_and_keeps_snapshot(): void
    {
        $o = $this->org();
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $c = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($c, $type, 'individual', 4);
        $this->ben($o, '1');
        $cs->transition($c, 'preparing');
        $svc = new EntitlementService();
        $this->assertSame(1, $svc->generate($c->fresh()));
        $this->assertSame(0, $svc->generate($c->fresh()));
        $this->assertSame(1, Entitlement::count());
    }

    public function test_partial_then_complete_delivery(): void
    {
        [$o, $c, $type, $admin] = $this->setup3();
        $svc = new EntitlementService();
        $e = Entitlement::where('campaign_id', $c->id)->firstOrFail();

        $e = $svc->recordDelivery($e, [$type->id => 10], $admin);
        $this->assertSame('partial', $e->status);
        $this->assertSame('15.00', $svc->remaining($e)[$type->id]);

        $e = $svc->recordDelivery($e, [$type->id => 15], $admin);
        $this->assertSame('complete', $e->status);
        $this->assertSame('0.00', $svc->remaining($e)[$type->id]);
    }

    public function test_cannot_deliver_more_than_remaining(): void
    {
        [$o, $c, $type, $admin] = $this->setup3();
        $e = Entitlement::where('campaign_id', $c->id)->firstOrFail();
        $this->expectException(ValidationException::class);
        (new EntitlementService())->recordDelivery($e, [$type->id => 25.01], $admin);
    }

    public function test_close_without_full_delivery_needs_reason_and_permission(): void
    {
        [$o, $c, $type, $admin] = $this->setup3();
        $svc = new EntitlementService();
        $e = Entitlement::where('campaign_id', $c->id)->firstOrFail();
        $svc->recordDelivery($e, [$type->id => 5], $admin);

        $weak = $this->userWith($o, []);
        try {
            $svc->close($e, 'moved away', $weak);
            $this->fail('should need permission');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('permission', $ex->errors());
        }
        try {
            $svc->close($e, '  ', $admin);
            $this->fail('should need reason');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('reason', $ex->errors());
        }

        $e = $svc->close($e, 'moved away', $admin);
        $this->assertSame('closed', $e->status);
        // undelivered quantity is NOT counted as delivered
        $this->assertSame('5.00', (string) $e->items()->first()->delivered_quantity);
        $this->expectException(ValidationException::class);
        $svc->recordDelivery($e, [$type->id => 1], $admin);
    }

    public function test_delivery_only_when_campaign_active(): void
    {
        $o = $this->org();
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $c = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($c, $type, 'individual', 4);
        $this->ben($o, '1');
        $cs->transition($c, 'preparing');
        $svc = new EntitlementService();
        $svc->generate($c->fresh());
        $e = Entitlement::firstOrFail();
        $this->expectException(ValidationException::class);
        $svc->recordDelivery($e, [$type->id => 1]);
    }

    public function test_status_flow_rules(): void
    {
        $o = $this->org();
        $cs = new CampaignService();
        $c = $cs->create($o->id, 'W', 'W');
        $admin = $this->userWith($o, ['campaigns.approve', 'campaigns.cancel']);

        try {
            $cs->transition($c, 'active');
            $this->fail('draft -> active must fail');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
        $cs->transition($c, 'preparing');
        try {
            $cs->transition($c->fresh(), 'approved', $admin);
            $this->fail('approval without items must fail');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }
        $c = $cs->transition($c->fresh(), 'cancelled', $admin, 'not needed');
        $this->assertSame('cancelled', $c->status);
        $this->expectException(ValidationException::class);
        $cs->transition($c, 'preparing');
    }

    public function test_approval_needs_permission(): void
    {
        $o = $this->org();
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $c = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($c, $type, 'individual', 1);
        $cs->transition($c, 'preparing');
        $this->expectException(ValidationException::class);
        $cs->transition($c->fresh(), 'approved', $this->userWith($o, []));
    }

    public function test_items_locked_after_preparing(): void
    {
        [$o, $c, $type] = $this->setup3();
        $this->expectException(ValidationException::class);
        (new CampaignService())->setAidItem($c, $type, 'individual', 99);
    }

    public function test_aid_type_from_other_org_rejected(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $cs = new CampaignService();
        $type = $cs->createAidType($b->id, 'Food', 'FOOD');
        $c = $cs->create($a->id, 'W', 'W');
        $this->expectException(InvalidArgumentException::class);
        $cs->setAidItem($c, $type, 'individual', 1);
    }

    public function test_area_eligibility_includes_child_areas(): void
    {
        $o = $this->org();
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $camp = $areas->create($o->id, 'camp', 'Camp', 'K', $city->id);
        $other = $areas->create($o->id, 'city', 'Other', 'O');
        $hs = new HouseholdService();
        $inCamp = $this->ben($o, '1');
        $elsewhere = $this->ben($o, '2');
        foreach ([[$inCamp, $camp], [$elsewhere, $other]] as $i => [$b, $area]) {
            $h = $hs->create($o->id, 'H'.$i);
            $hs->addMember($h, $b, true);
            $hs->changeAddress($h, $area, null);
        }
        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Food', 'FOOD');
        $c = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($c, $type, 'household', 1, 0, ['area_ids' => [$city->id]]);
        $cs->transition($c, 'preparing');
        (new EntitlementService())->generate($c->fresh());

        $this->assertSame(1, Entitlement::count());
        $this->assertSame($inCamp->currentMembership()->sole()->household_id, Entitlement::first()->household_id);
    }
}
