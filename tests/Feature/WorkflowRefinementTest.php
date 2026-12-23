<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Approvals\Services\OperationPolicies;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Services\KinshipService;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Services\EligibilityRules;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use App\Modules\Imports\Services\FamilyWorkbook;
use App\Modules\Imports\Services\ImportErrorWorkbook;
use App\Modules\Imports\Services\ImportService;
use App\Modules\Imports\Services\Spreadsheet;
use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class WorkflowRefinementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private Center $center;
    private Area $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org=Organization::create(['name'=>'Workflow fixture','slug'=>'workflow']);
        $this->city=Area::create(['organization_id'=>$this->org->id,'name'=>'غزة التجريبية','name_en'=>'Fixture City','code'=>'C','level'=>'city']);
        $this->center=Center::create(['organization_id'=>$this->org->id,'name'=>'Test Center','code'=>'CTR','area_id'=>$this->city->id]);
        $this->admin=$this->employee('admin');
        $this->actingAs($this->admin);
    }

    private function employee(string $template,?Center $center=null): User
    {
        $user=User::factory()->create();
        Membership::create(['organization_id'=>$this->org->id,'center_id'=>$center?->id,'user_id'=>$user->id,
            'role_id'=>RoleTemplates::ensure($this->org->id,$template)->id]);

        return $user;
    }

    private function person(string $id,?string $gender=null): Beneficiary
    {
        return Beneficiary::create(['organization_id'=>$this->org->id,'national_id'=>$id,'full_name'=>'Synthetic Person '.$id,
            'beneficiary_number'=>'FIX-'.$id,'gender'=>$gender]);
    }

    public function test_unregistered_member_and_existing_beneficiary_link_keep_the_history(): void
    {
        $head=$this->person('000000001','male');
        $this->post("/admin/beneficiaries/{$head->id}/family")->assertSessionHasNoErrors();
        $family=$head->currentMembership()->firstOrFail()->household_id;
        $url="/admin/households/{$family}/members";
        $this->postJson($url,['national_id'=>'000000002','relationship'=>'fiction','name'=>'Fixture child'])->assertUnprocessable();
        $this->postJson($url,['national_id'=>'000000002','relationship'=>'daughter','gender'=>'male','name'=>'Fixture child'])->assertUnprocessable();
        $this->post($url,['national_id'=>'000000002','relationship'=>'son','gender'=>'male','name'=>'Fixture child'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('beneficiaries',1);
        $this->get("/admin/households/{$family}?lang=en")->assertOk()->assertSee('Fixture child')->assertSee('Son');
        $this->postJson('/admin/beneficiaries',['national_id'=>'000000002','full_name_en'=>'Fixture child'])
            ->assertUnprocessable()->assertJsonValidationErrors('national_id');
        $this->assertDatabaseMissing('beneficiaries',['national_id'=>'000000002']);
        $this->assertDatabaseHas('household_residents',['national_id'=>'000000002','left_at'=>null]);
        $registered=$this->person('000000003','male');
        $this->post($url,['national_id'=>$registered->national_id,'relationship'=>'son'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('household_members',['beneficiary_id'=>$registered->id,'relationship'=>'son','household_id'=>$family]);
        $this->assertSame(1,Household::findOrFail($family)->currentResidents()->count());
    }

    public function test_appointment_generation_uses_address_and_center_capacity_without_moving_existing_dates(): void
    {
        $campaign=app(CampaignService::class)->create($this->org->id,'Appointment fixture');
        $campaign->update(['status'=>'preparing']);
        $aid=app(CampaignService::class)->createAidType($this->org->id,'Appointment aid');
        app(CampaignService::class)->setAidItem($campaign,$aid,'individual',1);
        $home=app(\App\Modules\Beneficiaries\Services\HouseholdService::class);
        $members=[];
        foreach (['000000103','000000104','000000105','000000106','000000107'] as $nationalId) {
            $members[]=$this->person($nationalId);
        }
        foreach (array_slice($members,0,3) as $member) {
            $home->setOverride($member,$this->city,null);
        }
        $household=$home->create($this->org->id,'APPOINTMENT-FAMILY');
        $home->addMember($household,$members[4],true);
        app(\App\Modules\Campaigns\Services\EntitlementService::class)->generate($campaign);
        $this->assertDatabaseMissing('entitlements',['campaign_id'=>$campaign->id,'beneficiary_id'=>$members[4]->id]);
        $first=\Carbon\CarbonImmutable::parse(\App\Support\OperationalDate::today())->addDays(2)->toDateString();
        $second=\Carbon\CarbonImmutable::parse($first)->addDays(2)->toDateString();
        $extra=\Carbon\CarbonImmutable::parse($second)->addDays(2)->toDateString();
        $path="/admin/campaigns/{$campaign->id}/assignments";
        $this->get("/admin/campaigns/{$campaign->id}")->assertOk()->assertSee('data-schedule-form',false);
        $this->post($path.'/generate',['dates'=>[$second,$first],'daily_capacity'=>1])->assertSessionHasNoErrors();
        $assignments=DB::table('distribution_assignments')->where('campaign_id',$campaign->id);
        $this->assertSame(3,(clone $assignments)->where('center_id',$this->center->id)->count());
        $this->assertSame(1,(clone $assignments)->where('scheduled_on',$first)->count());
        $this->assertSame(1,(clone $assignments)->where('scheduled_on',$second)->count());
        $this->assertSame(1,(clone $assignments)->whereNull('scheduled_on')->count());
        $existing=(clone $assignments)->where('scheduled_on',$first)->value('id');
        app(OperationPolicies::class)->save($this->org->id,'distribution_event',[['kind'=>'administrator']],$this->admin);
        $this->post($path.'/generate',['dates'=>[$first,$second,$extra],'daily_capacity'=>1])->assertSessionHasNoErrors();
        $request = DB::table('approval_requests')->where('type','distribution_event')->sole();
        $this->assertSame(0,(clone $assignments)->where('scheduled_on',$extra)->count());
        $this->get('/admin/approvals')->assertOk()->assertSee($extra);
        $this->actingAs($this->employee('admin'))->post("/admin/approvals/{$request->id}/decide",['decision'=>'approve'])
            ->assertSessionHasNoErrors();
        $this->assertSame($existing,(clone $assignments)->where('scheduled_on',$first)->value('id'));
        $this->assertSame(1,(clone $assignments)->where('scheduled_on',$extra)->count());
        $this->get($path.'?date='.$extra)->assertOk()->assertSee($extra);
    }

    public function test_a_legacy_individual_entitlement_cannot_be_delivered_to_a_household_member(): void
    {
        $person=$this->person('000000108');
        $campaign=app(CampaignService::class)->create($this->org->id,'Former individual');
        $campaign->update(['status'=>'preparing']);
        $aid=app(CampaignService::class)->createAidType($this->org->id,'One item');
        app(CampaignService::class)->setAidItem($campaign,$aid,'individual',1);
        $service=app(\App\Modules\Campaigns\Services\EntitlementService::class);
        $service->generate($campaign,[$person->id]);
        $individual=$campaign->entitlements()->sole();
        $households=app(\App\Modules\Beneficiaries\Services\HouseholdService::class);
        $household=$households->create($this->org->id,'FORMER-INDIVIDUAL');
        $households->addMember($household,$person,true);
        $campaign->update(['status'=>'active']);
        try {
            $service->recordDelivery($individual,[$aid->id=>1],$this->admin);
            $this->fail('The historic entitlement must be blocked on new delivery.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('entitlement',$e->errors());
        }
        $this->assertDatabaseHas('entitlements',['id'=>$individual->id,'status'=>'open']);
        $lookup=app(\App\Modules\Distribution\Services\DistributionService::class)
            ->lookup($this->org->id,$campaign,$person->national_id,$this->center->id);
        $this->assertSame([],$lookup['entitlements']);
    }

    public function test_area_admin_rejects_typographic_duplicates_under_the_same_parent(): void
    {
        $service = app(\App\Modules\Geo\Services\AreaService::class);
        $service->save($this->org->id,['name'=>'الأمل الغربي','name_en'=>'West Hope','level'=>'neighborhood','parent_id'=>$this->city->id]);
        $this->postJson('/admin/geo/areas',['name'=>'الاَمـل  الغربي','level'=>'neighborhood','parent_id'=>$this->city->id])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/admin/geo/areas',['name'=>'اسم مختلف','name_en'=>'west  HOPE','level'=>'neighborhood','parent_id'=>$this->city->id])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $other = $service->create($this->org->id,'city','Another city','OTHER');
        $service->save($this->org->id,['name'=>'الامل الغربي','level'=>'neighborhood','parent_id'=>$other->id]);
        $this->assertDatabaseHas('areas',['parent_id'=>$other->id,'name'=>'الامل الغربي']);
    }

    public function test_centers_require_a_valid_geographic_path(): void
    {
        $area=Area::create(['organization_id'=>$this->org->id,'name'=>'الحي','name_en'=>'Fixture District',
            'code'=>'N','level'=>'neighborhood','parent_id'=>$this->city->id]);
        $this->postJson('/admin/geo/centers',['name'=>'No Location'])->assertUnprocessable();
        $this->postJson('/admin/geo/centers',['name'=>'Broken Chain','geo_path'=>[$area->id]])->assertUnprocessable();
        $this->post('/admin/geo/centers',['name'=>'Located Center','geo_path'=>[$this->city->id,$area->id],'address'=>'Synthetic address'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('centers',['name'=>'Located Center','area_id'=>$area->id]);
        $this->get('/admin/geo?q=Fixture')->assertOk()->assertSee('Located Center');
    }

    public function test_center_campaign_and_employee_policy_chain_uses_scope_and_can_be_disabled(): void
    {
        $manager=$this->employee('center_manager',$this->center);
        $supervisor=$this->employee('supervisor',$this->center);
        $policy=app(OperationPolicies::class);
        $policy->save($this->org->id,'campaign_create',[['kind'=>'supervisor'],['kind'=>'administrator']],$this->admin);
        $this->actingAs($manager)->post('/center/campaigns',['name'=>'Pending Campaign'])->assertSessionHasNoErrors();
        $request=DB::table('approval_requests')->where('type','campaign_create')->first();
        $this->assertNotNull($request);
        $this->assertDatabaseMissing('campaigns',['name'=>'Pending Campaign']);
        $level=ob_get_level();
        $this->get('/admin/approvals')->assertOk()->assertSee('Pending Campaign');
        $this->assertSame($level,ob_get_level(),'Approvals page leaves output buffers open');
        $this->postJson("/admin/approvals/{$request->id}/decide",['decision'=>'approve'])->assertUnprocessable();
        $this->actingAs($supervisor)->post("/admin/approvals/{$request->id}/decide",['decision'=>'approve'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('campaigns',['name'=>'Pending Campaign']);
        $policy->save($this->org->id,'campaign_create',[],$this->admin);
        $this->actingAs($this->admin)->post("/admin/approvals/{$request->id}/decide",['decision'=>'approve'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('campaigns',['name'=>'Pending Campaign','owner_center_id'=>$this->center->id]);
        $this->actingAs($manager)->post('/center/campaigns',['name'=>'Direct Campaign'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('campaigns',['name'=>'Direct Campaign']);
        $this->postJson('/center/staff',['name'=>'Missing Fields','email'=>'new@example.test','password'=>'temporary-pass'])
            ->assertUnprocessable()->assertJsonValidationErrors(['national_id','mobile','date_of_birth','gender','geo_path','address_line']);

        $policy->save($this->org->id,'employee_add',[['kind'=>'administrator']],$this->admin);
        $data=['name'=>'New Employee','email'=>'new@example.test','password'=>'temporary-pass','national_id'=>'000021478',
            'mobile'=>'0591234567','date_of_birth'=>'1999-01-01','gender'=>'male','geo_path'=>[$this->city->id],'address_line'=>'Test','role'=>'distribution_clerk'];
        Storage::fake('local');
        $data['photo']=\Illuminate\Http\UploadedFile::fake()->createWithContent('employee.png',base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jp1sAAAAASUVORK5CYII='));
        $this->post('/center/staff',$data)->assertSessionHasNoErrors();
        $entry=DB::table('approval_requests')->where('type','employee_add')->first();
        $this->assertNotNull($entry);
        $this->assertStringNotContainsString('temporary-pass',$entry->payload);
        $this->assertDatabaseMissing('users',['email'=>'new@example.test']);
        $this->actingAs($this->admin)->post("/admin/approvals/{$entry->id}/decide",['decision'=>'approve'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users',['email'=>'new@example.test','national_id'=>'000021478']);
        $employee=User::where('email','new@example.test')->firstOrFail();
        Storage::disk('local')->assertExists($employee->photo_path);
        $this->get("/admin/users/{$employee->id}/photo")->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
    }

    public function test_cancelling_a_campaign_releases_only_its_reservations_without_moving_stock(): void
    {
        $campaigns = app(CampaignService::class);
        $campaign = $campaigns->create($this->org->id,'Cancelled reservation');
        $other = $campaigns->create($this->org->id,'Reservation still active');
        $inventory = app(InventoryService::class);
        $warehouse = $inventory->createWarehouse($this->org->id,'Fixture store');
        $item = $inventory->createItem($this->org->id,'Fixture inventory');
        $inventory->receive($this->org->id,$warehouse,$item,30,null,null,$this->admin);
        $first = $inventory->reserve($this->org->id,$campaign->id,$item,$warehouse,10,$this->admin);
        $second = $inventory->reserve($this->org->id,$other->id,$item,$warehouse,5,$this->admin);
        $campaigns->transition($campaign,'cancelled',$this->admin,'Fixture cancellation');
        $this->assertDatabaseHas('stock_reservations',['id'=>$first,'status'=>'released','quantity'=>10]);
        $this->assertDatabaseHas('stock_reservations',['id'=>$second,'status'=>'active','quantity'=>5]);
        $this->assertSame(500,$inventory->reserved($this->org->id,$warehouse,$item));
        $this->assertSame(3000,$inventory->available($this->org->id,$warehouse,$item));
        $this->assertDatabaseCount('stock_movements',1);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $inventory->reserve($this->org->id,$campaign->id,$item,$warehouse,1,$this->admin);
    }

    public function test_rules_combine_conditions_and_stock_plan_does_not_move_stock(): void
    {
        $person=$this->person('000000078','female');
        $person->update(['date_of_birth'=>'1990-04-05']);
        $rules=app(EligibilityRules::class);
        $tree=$rules->fromJson($this->org->id,json_encode(['match'=>'all','rules'=>[
            ['field'=>'gender','op'=>'eq','value'=>'female'], ['match'=>'any','rules'=>[
                ['field'=>'age','op'=>'gte','value'=>25],
                ['field'=>'previous_count','op'=>'gte','value'=>1,'window_days'=>90],
            ]],
        ]]));
        $this->assertTrue($rules->evaluate($person,$tree)['matches']);
        $this->assertFalse($rules->evaluate($this->person('000000079','male'),$tree)['matches']);
        $campaign=app(CampaignService::class)->create($this->org->id,'Fixture Campaign');
        $service=app(InventoryService::class);
        $warehouse=$service->createWarehouse($this->org->id,'Warehouse',centerId:$this->center->id);
        $tarp=$service->createItem($this->org->id,'Tarp');
        $rope=$service->createItem($this->org->id,'Rope');
        foreach ([$tarp,$rope] as $id) {
            $service->receive($this->org->id,$warehouse,$id,30,null,null,$this->admin);
        }
        $aid=app(CampaignService::class)->createAidType($this->org->id,'Shelter');
        app(CampaignService::class)->setAidItem($campaign,$aid,'individual',1,rules:['tree'=>$tree],stockPlan:[
            ['stock_item_id'=>$tarp,'planned_quantity'=>20,'units_per_entitlement'=>1],
            ['stock_item_id'=>$rope,'planned_quantity'=>10,'units_per_entitlement'=>2],
        ]);
        $this->assertSame(3000,$service->available($this->org->id,$warehouse,$rope));
        $service->reserve($this->org->id,$campaign->id,$rope,$warehouse,8,$this->admin);
        $this->assertSame(3000,$service->available($this->org->id,$warehouse,$rope));
        DB::transaction(fn ()=>$service->consumeForDelivery($this->org->id,$campaign->id,$this->center->id,[$aid->id=>3],
            'synthetic-receipt',$this->admin));
        $this->assertSame(2400,$service->available($this->org->id,$warehouse,$rope));
        $this->assertSame(2700,$service->available($this->org->id,$warehouse,$tarp));
        $this->assertSame(200,$service->reserved($this->org->id,$warehouse,$rope));
        $this->post("/admin/campaigns/{$campaign->id}/eligibility",['rule_tree'=>json_encode($tree),'explain_national_id'=>$person->national_id])
            ->assertOk()->assertSee($person->displayName())->assertSee('مطابق');
        $previous=$rules->fromJson($this->org->id,json_encode(['field'=>'previous_type','op'=>'ne','value'=>$aid->id,'window_days'=>90]));
        $this->assertTrue($rules->evaluate($person,$previous)['matches']);
        $this->get("/admin/campaigns/{$campaign->id}?lang=ar")->assertOk()->assertSee('تواريخ الحملة')
            ->assertSee('تاريخ النهاية')->assertDontSee('????');
    }

    public function test_excel_leaves_conflicting_spouses_unresolved_and_accepts_an_explicit_mother(): void
    {
        Storage::fake('local');
        $father=$this->person('000000091','male');
        $registeredSpouse=$this->person('000000092','female');
        app(KinshipService::class)->link($father,$registeredSpouse,'spouse',$this->admin);
        $writer=new Writer();
        $writer->openToFile(Storage::disk('local')->path('conflicting-spouses.xlsx'));
        $writer->addRow(Row::fromValues(FamilyWorkbook::MAIN));
        $writer->addRow(Row::fromValues([null,'000000093','Second Spouse Claim Fixture','married',null,null,null,null,null,null,$father->national_id]));
        $writer->addNewSheetAndMakeItCurrent()->setName('Children');
        $writer->addRow(Row::fromValues(FamilyWorkbook::CHILDREN));
        $writer->addRow(Row::fromValues([null,'000000094','Ambiguous Child',null,$father->national_id]));
        $writer->addRow(Row::fromValues([null,'000000095','Explicit Child',null,$father->national_id,'000000093']));
        $writer->close();

        $service=app(ImportService::class);
        $batch=$service->preview($this->org->id,'beneficiaries','conflicting-spouses.xlsx','conflicting-spouses.xlsx',$this->admin);
        $service->confirm($this->org->id,$batch,[],$this->admin);
        $uncertain=Beneficiary::where('national_id','000000094')->firstOrFail();
        $explicit=Beneficiary::where('national_id','000000095')->firstOrFail();
        $explicitMother=Beneficiary::where('national_id','000000093')->firstOrFail();
        $this->assertDatabaseMissing('beneficiary_kinships',['beneficiary_id'=>$uncertain->id,'kind'=>'mother']);
        $this->assertDatabaseHas('beneficiary_kinships',['beneficiary_id'=>$explicit->id,'kind'=>'mother','relative_id'=>$explicitMother->id]);
        $this->assertStringContainsString('أكثر من قرينة زواج',DB::table('import_rows')
            ->where('import_batch_id',$batch)->where('national_id',$uncertain->national_id)->value('mother_resolution'));
    }

    public function test_blank_mother_is_resolved_from_one_registered_spouse_and_conflicts_are_reported(): void
    {
        Storage::fake('local');
        $father=$this->person('000000081','male');
        $mother=$this->person('000000082','female');
        app(KinshipService::class)->link($father,$mother,'spouse',$this->admin);
        $path=Storage::disk('local')->path('children.xlsx');
        $writer=new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(FamilyWorkbook::MAIN));
        $writer->addNewSheetAndMakeItCurrent()->setName('أبناء');
        $writer->addRow(Row::fromValues(FamilyWorkbook::CHILDREN));
        $writer->addRow(Row::fromValues([null,'000000083','First Child Example',null,$father->national_id]));
        $writer->addRow(Row::fromValues([null,'000000084','Missing Child Example',null,'999001111']));
        $writer->close();

        $service=app(ImportService::class);
        $batch=$service->preview($this->org->id,'beneficiaries','children.xlsx','children.xlsx',$this->admin);
        $service->confirm($this->org->id,$batch,[],$this->admin);
        $kid=Beneficiary::where('national_id','000000083')->firstOrFail();
        $this->assertDatabaseHas('beneficiary_kinships',['beneficiary_id'=>$kid->id,'kind'=>'mother','relative_id'=>$mother->id]);
        $this->assertDatabaseHas('import_rows',['national_id'=>'000000084','source_line'=>3,'serial_number'=>'2','original_sheet'=>'أبناء']);
        $report=Storage::disk('local')->path('errors.xlsx');
        app(ImportErrorWorkbook::class)->write($this->org->id,$batch,$report);
        $zip=new ZipArchive();
        $this->assertTrue($zip->open($report));
        $this->assertStringContainsString('قرابات ناقصة',$zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('000000084',$zip->getFromName('xl/worksheets/sheet4.xml'));
        $zip->close();

        $template=Storage::disk('local')->path('template.xlsx');
        FamilyWorkbook::writeTemplate($template,false,$this->org->id);
        $this->assertCount(1,iterator_to_array(Spreadsheet::read($template,true)));
        $this->assertTrue($zip->open($template));
        $this->assertStringContainsString('name="أبناء"',$zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('showGridLines="true"',$zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertMatchesRegularExpression('/<c r="A4"[^>]*><v>1<\/v><\/c>/', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringNotContainsString('<f>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
    }
}
