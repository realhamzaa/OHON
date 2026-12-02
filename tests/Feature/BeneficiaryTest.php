<?php

namespace Tests\Feature;

use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class BeneficiaryTest extends TestCase
{
    use RefreshDatabase;

    private function org(string $s): Organization
    {
        return Organization::create(['name' => $s, 'slug' => $s]);
    }

    private function ben(Organization $o, string $nid, string $name = 'Ali')
    {
        return (new BeneficiaryService())->create($o->id, ['full_name' => $name, 'national_id' => $nid]);
    }

    public function test_national_id_unique_per_org_but_not_across_orgs(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $this->ben($a, '400000001');
        $this->ben($b, '400000001'); // other org: allowed

        $this->expectException(ValidationException::class);
        $this->ben($a, ' 400000001 ');
    }

    public function test_national_id_keeps_leading_zeros_and_numbers_increment(): void
    {
        $a = $this->org('a');
        $x = $this->ben($a, '0012345');
        $y = $this->ben($a, '0012346');
        $this->assertSame('0012345', $x->fresh()->national_id);
        $this->assertSame('B-000001', $x->beneficiary_number);
        $this->assertSame('B-000002', $y->beneficiary_number);
    }

    public function test_update_keeps_history(): void
    {
        $a = $this->org('a');
        $x = $this->ben($a, '1', 'Old Name');
        (new BeneficiaryService())->update($x, ['full_name' => 'New Name']);
        $this->assertSame('New Name', $x->fresh()->full_name);
        $h = $x->histories()->first();
        $this->assertSame('Old Name', $h->old_values['full_name']);
    }

    public function test_transfer_preserves_history_and_single_current_household(): void
    {
        $a = $this->org('a');
        $svc = new HouseholdService();
        $h1 = $svc->create($a->id, 'H1');
        $h2 = $svc->create($a->id, 'H2');
        $x = $this->ben($a, '1');
        $svc->addMember($h1, $x, true);
        $svc->transfer($x, $h2);

        $this->assertSame(2, HouseholdMember::where('beneficiary_id', $x->id)->count());
        $this->assertSame(1, HouseholdMember::where('beneficiary_id', $x->id)->whereNull('left_at')->count());
        $this->assertSame($h2->id, $x->currentMembership()->first()->household_id);
        $this->assertSame(0, HouseholdMember::where('household_id', $h1->id)->whereNull('left_at')->count());
    }

    public function test_only_one_head_per_household(): void
    {
        $a = $this->org('a');
        $svc = new HouseholdService();
        $h = $svc->create($a->id, 'H1');
        $x = $this->ben($a, '1');
        $y = $this->ben($a, '2');
        $svc->addMember($h, $x, true);
        $svc->addMember($h, $y);
        $svc->setHead($h, $y);
        $this->assertSame(1, HouseholdMember::where('household_id', $h->id)->whereNull('left_at')->where('is_head', true)->count());
        $this->assertTrue($y->currentMembership()->first()->is_head);
    }

    public function test_beneficiary_without_household_is_allowed(): void
    {
        $a = $this->org('a');
        $x = $this->ben($a, '1');
        $this->assertNull((new HouseholdService())->effectiveAddress($x));
    }

    public function test_cannot_mix_organizations(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $svc = new HouseholdService();
        $h = $svc->create($a->id, 'H1');
        $y = $this->ben($b, '1');
        $this->expectException(InvalidArgumentException::class);
        $svc->addMember($h, $y);
    }

    public function test_address_history_and_inheritance_with_override(): void
    {
        $a = $this->org('a');
        $areas = new AreaService();
        $city = $areas->create($a->id, 'city', 'City', 'C');
        $camp = $areas->create($a->id, 'camp', 'Camp', 'K', $city->id);
        $svc = new HouseholdService();
        $h = $svc->create($a->id, 'H1');
        $x = $this->ben($a, '1');
        $svc->addMember($h, $x, true);

        $svc->changeAddress($h, $city, 'street 1');
        $svc->changeAddress($h, $camp, 'tent 5');

        $this->assertSame(2, HouseholdAddress::where('household_id', $h->id)->count());
        $this->assertSame(1, HouseholdAddress::where('household_id', $h->id)->whereNull('valid_to')->count());
        $eff = $svc->effectiveAddress($x);
        $this->assertSame($camp->id, $eff['area_id']);
        $this->assertSame('household', $eff['source']);

        $svc->setOverride($x, $city, 'work');
        $this->assertSame('override', $svc->effectiveAddress($x->fresh())['source']);
    }

    public function test_area_cannot_have_parent_or_center_from_other_org(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $areas = new AreaService();
        $pa = $areas->create($a->id, 'city', 'P', 'P');
        $this->expectException(InvalidArgumentException::class);
        $areas->create($b->id, 'camp', 'X', 'X', $pa->id);
    }

    public function test_default_center_is_unique_and_inherited_from_parent(): void
    {
        $a = $this->org('a');
        $areas = new AreaService();
        $city = $areas->create($a->id, 'city', 'City', 'C');
        $camp = $areas->create($a->id, 'camp', 'Camp', 'K', $city->id);
        $c1 = Center::create(['organization_id' => $a->id, 'name' => 'c1', 'code' => 'C1']);
        $c2 = Center::create(['organization_id' => $a->id, 'name' => 'c2', 'code' => 'C2']);

        $areas->mapCenter($city, $c1, true);
        $this->assertSame($c1->id, $areas->defaultCenter($camp)->id);

        $areas->mapCenter($city, $c2, true);
        $this->assertSame($c2->id, $areas->defaultCenter($city)->id);
        $this->assertSame(1, $city->centers()->wherePivot('is_default', true)->count());
    }

    public function test_area_center_other_org_rejected(): void
    {
        $a = $this->org('a');
        $b = $this->org('b');
        $area = (new AreaService())->create($a->id, 'city', 'City', 'C');
        $cb = Center::create(['organization_id' => $b->id, 'name' => 'c', 'code' => 'C']);
        $this->expectException(InvalidArgumentException::class);
        (new AreaService())->mapCenter($area, $cb);
    }
}
