<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdAddress;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AddressService;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function setupOrg(): array
    {
        $o = Organization::create(['name' => 'adr', 'slug' => 'adr']);
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, 'admin')->id]);

        return [$o, $u];
    }

    public function test_three_level_address_is_saved_and_shown(): void
    {
        [$o, $u] = $this->setupOrg();
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'غزة', 'C1');
        $nbh = $areas->create($o->id, 'neighborhood', 'الرمال', 'N1', $city->id);
        $other = $areas->create($o->id, 'city', 'رفح', 'C2');
        $h = (new HouseholdService())->create($o->id, 'H1');

        $this->actingAs($u)->post("/admin/households/{$h->id}/address", ['city_id' => $city->id, 'neighborhood_id' => $nbh->id, 'address_line' => 'بجوار مسجد'])->assertSessionHasNoErrors();
        $cur = HouseholdAddress::where('household_id', $h->id)->whereNull('valid_to')->first();
        $this->assertSame($nbh->id, $cur->area_id);
        $this->assertSame('بجوار مسجد', $cur->address_line);

        $svc = new AddressService();
        $this->assertSame(['city' => 'غزة', 'neighborhood' => 'الرمال'], $svc->parts($nbh->id));
        $this->assertSame('غزة › الرمال › بجوار مسجد', $svc->label($nbh->id, 'بجوار مسجد'));

        // neighbourhood that does not belong to the chosen city is rejected
        $this->actingAs($u)->post("/admin/households/{$h->id}/address", ['city_id' => $other->id, 'neighborhood_id' => $nbh->id])->assertSessionHasErrors('neighborhood_id');
        $this->actingAs($u)->get("/admin/households/{$h->id}")->assertOk()->assertSee('الرمال');
    }

    public function test_beneficiary_own_address_and_export_columns(): void
    {
        [$o, $u] = $this->setupOrg();
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'خان يونس', 'C1');
        $nbh = $areas->create($o->id, 'neighborhood', 'الأمل', 'N1', $city->id);

        $this->actingAs($u)->get('/admin/beneficiaries/create')->assertOk()->assertSee('العنوان التفصيلي');
        $this->actingAs($u)->post('/admin/beneficiaries', ['full_name' => 'سامي', 'national_id' => '555', 'city_id' => $city->id, 'neighborhood_id' => $nbh->id, 'address_line' => 'قرب المركز'])->assertSessionHasNoErrors();
        $b = \App\Modules\Beneficiaries\Models\Beneficiary::where('national_id', '555')->firstOrFail();
        $this->assertSame($nbh->id, $b->override_area_id);

        $this->actingAs($u)->get("/admin/beneficiaries/{$b->id}")->assertOk()->assertSee('خان يونس')->assertSee('قرب المركز');
        $this->actingAs($u)->get("/admin/beneficiaries/{$b->id}/edit")->assertOk();
        $csv = $this->actingAs($u)->get('/admin/export/beneficiaries')->assertOk()->streamedContent();
        $this->assertStringContainsString('landmark', $csv);
    }

    public function test_permission_labels_are_arabic_for_every_code(): void
    {
        foreach (PermissionCatalog::ALL as $code) {
            $this->assertArrayHasKey($code, PermissionCatalog::LABELS);
            $this->assertNotSame($code, PermissionCatalog::label($code));
        }
        [$o, $u] = $this->setupOrg();
        $this->actingAs($u)->get('/admin/approvals')->assertOk()->assertSee('اتخاذ قرار الموافقة')->assertDontSee('>approvals.decide<', false);
    }
}
