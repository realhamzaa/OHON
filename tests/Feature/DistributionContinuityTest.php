<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdIntake;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EligibilityRules;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Models\DistributionAssignment;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Distribution\Services\CancelDelivery;
use App\Modules\Distribution\Services\DistributionService;
use App\Modules\Distribution\Services\PreviousAssistance;
use App\Modules\Distribution\Services\PreviousAssistanceRequired;
use App\Modules\Geo\Services\AreaService;
use App\Modules\Imports\Services\CenterExportData;
use App\Modules\Imports\Services\ExportData;
use App\Modules\Reports\Services\ReportService;
use App\Support\OperationalDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DistributionContinuityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->withoutVite();
        $org = Organization::create(['name' => 'Synthetic Review', 'slug' => 'review']);
        $actor = User::factory()->create();
        Membership::create(['organization_id' => $org->id, 'user_id' => $actor->id, 'role_id' => RoleTemplates::ensure($org->id, 'admin')->id]);
        $areas = app(AreaService::class);
        $city = $areas->create($org->id, 'city', 'Example Region', 'SIM');
        $center = Center::create(['organization_id' => $org->id, 'name' => 'Centre A', 'code' => 'TEST1']);
        $other = Center::create(['organization_id' => $org->id, 'name' => 'Centre B', 'code' => 'TEST2']);
        $areas->mapCenter($city, $center, true);

        $this->actingAs($actor);

        return [$org, $actor, $city, $center, $other];
    }

    public function test_resident_history_follows_identity_and_delivery_date_across_campaigns(): void
    {
        [$org,$actor,$city,$center] = $this->fixture();
        $people = app(BeneficiaryService::class);
        $families = app(HouseholdService::class);
        $intake = app(HouseholdIntake::class);
        $campaigns = app(CampaignService::class);
        $entitlements = app(EntitlementService::class);
        $assignments = app(AssignmentService::class);
        $pos = app(DistributionService::class);
        $check = app(PreviousAssistance::class);
        $aid = $campaigns->createAidType($org->id, 'Kit', 'SAMPLE', 'kit');
        $head = $people->create($org->id, ['national_id' => '000009001', 'full_name_en' => 'Test Head']);
        $family = $families->forBeneficiary($head, $actor);
        $families->changeAddress($family, $city, 'Sample Address');
        $intake->add($family, ['national_id' => '000009002', 'name' => 'Test Member', 'relationship' => 'son'], $actor);
        $member = $family->currentResidents()->sole();
        $campaign = $campaigns->create($org->id, 'Household Campaign', 'C1');
        $campaigns->setAidItem($campaign, $aid, 'household', 0, 1);
        $campaigns->transition($campaign, 'preparing');
        $entitlements->generate($campaign);
        $tomorrow = Carbon::parse(OperationalDate::today())->addDays(2)->toDateString();
        $assignments->schedule($campaign, [$tomorrow], 5, $actor);
        $campaigns->transition($campaign->fresh(), 'approved', $actor);
        $campaigns->transition($campaign->fresh(), 'active');
        $campaign = $campaign->fresh();
        $entitlement = Entitlement::where('campaign_id', $campaign->id)->sole();
        $assignment = DistributionAssignment::where('campaign_id', $campaign->id)->sole();

        $this->assertSame(2, $entitlement->member_count);
        $this->get('/admin/beneficiaries/'.$head->id)->assertOk()->assertSee('Test Member');
        [,,$general] = app(ExportData::class)->dataset($org->id, 'campaign', ['campaign_id' => $campaign->id], $actor);
        [,,$atCenter] = app(CenterExportData::class)->dataset($org->id, 'center-beneficiaries', ['center_id' => $center->id]);
        $this->assertSame($head->national_id, $general->first()[0]);
        $this->assertSame($atCenter->first()[1], $general->first()[0]);
        $this->assertSame('Test Head', $general->first()[10]);
        $this->assertSame('warn', $pos->lookup($org->id, $campaign, $head->national_id, $center->id)['entitlements'][0]['early_delivery']);
        $receipt = $pos->deliver($campaign, $entitlement, $center->id, [$aid->id => 2], 'case-receipt', null, $actor);
        $this->travel(15)->minutes();
        $late = $people->create($org->id, ['national_id' => '000009003', 'full_name_en' => 'Late Joiner']);
        $families->addMember($family, $late, false, 'daughter', $actor);
        $history = fn ($person) => app(ReportService::class)->run('assistance', $org->id, ['national_id' => $person->national_id])['rows'];
        $this->assertSame([], $history($late));
        $intake->remove($family, $member->id, $actor);
        $former = $people->create($org->id, ['national_id' => '000009002', 'full_name_en' => 'Test Member']);
        $families->removeMember($late, $actor);
        foreach ([$former, $late] as $b) {
            $families->setOverride($b, $city, null);
        }
        $second = $campaigns->create($org->id, 'Individual Campaign', 'C2');
        $campaigns->setAidItem($second, $aid, 'individual', 1);
        $campaigns->transition($second, 'preparing');
        $entitlements->generate($second);
        $assignments->schedule($second, [$tomorrow], 5, $actor);
        $campaigns->transition($second->fresh(), 'approved', $actor);
        $campaigns->transition($second->fresh(), 'active');
        $second = $second->fresh();
        $formerEntitlement = Entitlement::where('campaign_id', $second->id)->where('beneficiary_id', $former->id)->sole();
        $lateEntitlement = Entitlement::where('campaign_id', $second->id)->where('beneficiary_id', $late->id)->sole();

        $this->assertCount(1, $history($former));
        $this->assertEmpty($check->forEntitlement($lateEntitlement, [$aid->id]));
        $this->assertSame(1, $check->forEntitlement($formerEntitlement, [$aid->id])[0]['count']);
        $rules = app(EligibilityRules::class);
        $rule = $rules->fromJson($org->id, json_encode(['field' => 'previous_type', 'op' => 'eq', 'value' => $aid->id]));
        $this->assertTrue($rules->evaluate($former, $rule)['matches']);
        $this->assertFalse($rules->evaluate($late, $rule)['matches']);
        try {
            $pos->deliver($second, $formerEntitlement, $center->id, [$aid->id => 1], 'second', null, $actor);
            $this->fail('A previous household receipt requires an explicit exception.');
        } catch (PreviousAssistanceRequired $error) {
            $this->assertSame($aid->id, $error->history[0]['aid_type_id']);
        }
        app(CancelDelivery::class)->cancel($receipt, $actor, 'Test reversal', false);
        $this->assertEmpty($history($former));
        $this->assertFalse($rules->evaluate($former, $rule)['matches']);
        $this->assertEmpty($check->forEntitlement($formerEntitlement, [$aid->id]));
    }

    public function test_transfer_preserves_capacity_and_the_campaign_controls_early_delivery(): void
    {
        [$org,$actor,$city,$center,$other] = $this->fixture();
        $service = app(CampaignService::class);
        $campaign = $service->create($org->id, 'Appointments', 'S1');
        $aid = $service->createAidType($org->id, 'Sample');
        $service->setAidItem($campaign, $aid, 'individual', 1);
        foreach (['000012345', '000012346'] as $id) {
            $person = app(BeneficiaryService::class)->create($org->id, ['national_id' => $id, 'full_name_en' => 'Example Person '.$id]);
            app(HouseholdService::class)->setOverride($person, $city, null);
        }
        $service->transition($campaign, 'preparing');
        app(EntitlementService::class)->generate($campaign);
        $day = Carbon::parse(OperationalDate::today())->addDays(2)->toDateString();
        $later = Carbon::parse($day)->addDay()->toDateString();
        $path = '/admin/campaigns/'.$campaign->id.'/assignments';
        $this->post($path.'/generate', ['dates' => [$day, $later], 'daily_capacity' => 1, 'early_delivery' => 'block'])->assertSessionHasNoErrors();
        $service->transition($campaign->fresh(), 'approved', $actor);
        $service->transition($campaign->fresh(), 'active');
        $campaign->refresh();
        $this->assertSame('block', $campaign->earlyDeliveryPolicy());
        $assignments = app(AssignmentService::class);
        $rows = DistributionAssignment::where('campaign_id', $campaign->id)->orderBy('scheduled_on')->get();
        $a = $rows[0];
        $b = $rows[1];
        $assignments->reassign($a, $other, 'Change site', $actor);
        $this->assertSame($day, $a->fresh()->scheduled_on->toDateString());
        try {
            $assignments->reassign($b, $other, 'No capacity', $actor, $day);
            $this->fail('A full slot must not be double booked.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('scheduled_on', $error->errors());
        }
        $this->assertSame($center->id, $b->fresh()->center_id);
        $this->assertSame($later, $b->fresh()->scheduled_on->toDateString());
        $assignments->reassign($b, $center, 'New date', $actor, $day);
        $assignments->reassign($b, $other, 'Next free day', $actor);
        $this->assertSame($later, $b->fresh()->scheduled_on->toDateString());
        $pos = app(DistributionService::class);
        $entitlement = Entitlement::findOrFail($a->entitlement_id);
        $deliver = fn () => $pos->deliver($campaign, $entitlement, $other->id, [$aid->id => 1], 'unique', null, $actor);
        try {
            $deliver();
            $this->fail('Server must enforce the campaign date.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('scheduled_on', $error->errors());
        }
        $this->assertDatabaseCount('distribution_receipts', 0);
        $this->post($path.'/generate', ['early_delivery' => 'warn'])->assertSessionHasNoErrors();
        $this->assertSame('warn', $campaign->fresh()->earlyDeliveryPolicy());
        $this->post($path.'/generate', ['early_delivery' => 'block'])->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->assertNotNull($deliver()->id);
    }

    public function test_export_includes_all_matching_rows_beyond_the_audit_preview(): void
    {
        [$org,$actor] = $this->fixture();
        foreach (array_chunk(range(1, 507), 100) as $chunk) {
            DB::table('audit_logs')->insert(array_map(fn ($id) => [
                'id' => Str::uuid()->toString(), 'organization_id' => $org->id, 'action' => 'fixture.check', 'subject_type' => 'Fixture', 'subject_id' => (string) $id,
            ],$chunk));
        }
        $filters = ['report_key' => 'audit', 'action' => 'fixture'];
        $this->assertCount(500,app(ReportService::class)->run('audit',$org->id,$filters)['rows']);
        [,,$rows] = app(ExportData::class)->dataset($org->id,'report',$filters,$actor);
        $this->assertCount(507,$rows->pluck(4)->unique()->all());
    }
}
