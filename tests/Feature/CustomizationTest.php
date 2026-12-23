<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Campaigns\Models\AidType;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Models\Area;
use App\Modules\Imports\Services\FamilyWorkbook;
use App\Modules\Imports\Services\ImportService;
use App\Modules\Imports\Services\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CustomizationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'Customization Test', 'slug' => 'customization-test']);
        $this->admin = $this->member('admin');
        $this->actingAs($this->admin);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        Membership::create(['organization_id' => $this->org->id, 'user_id' => $user->id,
            'role_id' => RoleTemplates::ensure($this->org->id, $role)->id]);

        return $user;
    }

    private function area(string $name, string $english, string $level, ?Area $parent = null): Area
    {
        $this->post('/admin/geo/areas', ['name'=>$name,'name_en'=>$english,'level'=>$level,'parent_id'=>$parent?->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Area::where('organization_id', $this->org->id)->where('name_en', $english)->firstOrFail();
    }

    public function test_codes_are_automatic_and_skip_occupied_references(): void
    {
        Campaign::create(['organization_id'=>$this->org->id,'code'=>'CMP-000001','name'=>'Existing']);
        $this->post('/admin/campaigns', ['name' => 'New'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('campaigns', ['name'=>'New','code'=>'CMP-000002']);
        $this->put('/admin/organization', ['name'=>'Customization Test','reference_prefixes'=>['campaign'=>'RELIEF']])
            ->assertSessionHasNoErrors();
        $this->post('/admin/campaigns', ['name'=>'Next'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('campaigns', ['name'=>'Next','code'=>'RELIEF-000003']);
        $this->assertDatabaseHas('campaigns', ['name'=>'Existing','code'=>'CMP-000001']);

        $this->post('/admin/beneficiaries', ['full_name_en'=>'Synthetic Person One','national_id'=>'000000012'])
            ->assertSessionHasNoErrors();
        $person = Beneficiary::where('national_id','000000012')->firstOrFail();
        $this->assertSame('B-000001', $person->beneficiary_number);
        $this->post("/admin/beneficiaries/{$person->id}/family")->assertSessionHasNoErrors();
        $this->assertSame('F-000001', $person->currentMembership()->firstOrFail()->household->code);
        $area=$this->area('مدينة صالحة','Valid City','city');
        $this->post('/admin/geo/centers', ['name'=>'Synthetic Center','geo_path'=>[$area->id]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('centers', ['name'=>'Synthetic Center', 'code'=>'CTR-000001']);
    }

    public function test_date_fields_validate_ranges_and_preserve_existing_dates(): void
    {
        $this->get('/admin/campaigns?lang=en')->assertOk()->assertSee('Today')
            ->assertSee('data-date-target="starts_on"', false);
        $this->postJson('/admin/campaigns', ['name'=>'Invalid','starts_on'=>'2026-06-02','ends_on'=>'2026-06-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->post('/admin/campaigns', ['name'=>'Dated','starts_on'=>'2026-06-01','ends_on'=>'2026-06-02'])
            ->assertSessionHasNoErrors();
        $campaign = Campaign::where('name','Dated')->firstOrFail();
        $this->get("/admin/campaigns/{$campaign->id}")->assertOk()->assertSee('value="2026-06-01"', false);
        $this->patchJson("/admin/campaigns/{$campaign->id}/dates", ['starts_on'=>'2026-06-03','ends_on'=>'2026-06-02'])
            ->assertUnprocessable();
        $this->assertSame('2026-06-01', $campaign->refresh()->starts_on->toDateString());

        $this->post('/admin/inventory/warehouses', ['name'=>'Synthetic Store'])->assertSessionHasNoErrors();
        $this->post('/admin/inventory/items', ['name'=>'Synthetic Stock'])->assertSessionHasNoErrors();
        $warehouse = DB::table('warehouses')->first();
        $item = DB::table('stock_items')->first();
        $this->assertSame('WH-000001', $warehouse->code);
        $this->assertSame('ITM-000001', $item->code);
        $body = ['warehouse_id'=>$warehouse->id,'stock_item_id'=>$item->id,'quantity'=>10,'received_on'=>'2025-01-02'];
        $this->postJson('/admin/inventory/receive', $body + ['produced_on'=>'2025-01-03'])->assertUnprocessable()
            ->assertJsonValidationErrors('produced_on');
        $this->post('/admin/inventory/receive', $body + ['produced_on'=>'2025-01-01','expires_on'=>'2026-12-30'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_batches', ['batch_no'=>'LOT-000001','produced_on'=>'2025-01-01','received_on'=>'2025-01-02']);
        $this->assertStringStartsWith('MOV-', DB::table('stock_movements')->value('public_reference'));
        $batch = DB::table('stock_batches')->first();
        $query = http_build_query(['warehouse_id' => $warehouse->id, 'stock_item_id' => $item->id]);
        $this->getJson('/admin/inventory/receipt-batches?'.$query)->assertOk()->assertJsonPath('0.batch_no', $batch->batch_no);
        $this->post('/admin/inventory/receive', array_replace($body, ['batch_id' => $batch->id, 'received_on' => '2025-01-04']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_batches', 1);
        $this->assertSame(20.0, (float) DB::table('stock_batches')->value('quantity'));
        $this->assertDatabaseHas('stock_movements', ['batch_id' => $batch->id, 'received_on' => '2025-01-04']);
    }

    public function test_managed_aid_types_keep_campaign_history_when_deactivated(): void
    {
        $this->post('/admin/aid-types/new', ['name'=>'غذاء','name_en'=>'Meal','category'=>'Food','description'=>'Fixture','unit'=>'box','is_active'=>1])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/aid-types');
        $aid = AidType::where('name_en','Meal')->firstOrFail();
        $this->assertSame('AID-000001', $aid->code);
        $this->post('/admin/campaigns', ['name'=>'History'])->assertSessionHasNoErrors();
        $campaign = Campaign::where('name','History')->firstOrFail();
        $this->post("/admin/campaigns/{$campaign->id}/items", ['aid_type_id'=>$aid->id,'mode'=>'individual','base_quantity'=>1])
            ->assertSessionHasNoErrors();
        $this->put("/admin/aid-types/{$aid->id}", ['name'=>'وجبة','name_en'=>'Ration','unit'=>'box','is_active'=>0])
            ->assertSessionHasNoErrors();
        $this->get('/admin/aid-types?lang=en&q=Ration&status=inactive')->assertOk()->assertSee('Ration');
        $this->assertDatabaseHas('campaign_aid_items', ['campaign_id'=>$campaign->id,'aid_type_id'=>$aid->id]);
        $this->postJson("/admin/campaigns/{$campaign->id}/items", ['aid_type_id'=>$aid->id,'mode'=>'individual','base_quantity'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('aid_type_id');
        $this->actingAs($this->member('data_entry'))->get('/admin/aid-types')->assertForbidden();
    }

    public function test_configured_geographic_paths_validate_and_preserve_older_locations(): void
    {
        $city = $this->area('مدينة تجريبية','Test City','city');
        $neighborhood = $this->area('حي تجريبي','Test Neighborhood','neighborhood',$city);
        $this->post('/admin/geo/levels', ['key'=>'sector','name'=>'قطاع','name_en'=>'Sector','parent_level'=>'neighborhood'])
            ->assertSessionHasNoErrors();
        $sector = $this->area('قطاع تجريبي','Test Sector','sector',$neighborhood);
        $this->postJson('/admin/geo/areas', ['name'=>'Invalid','level'=>'sector','parent_id'=>$city->id])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->putJson("/admin/geo/areas/{$city->id}", ['name'=>$city->name,'level'=>'city','is_active'=>1,'parent_id'=>$sector->id])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->get('/admin/beneficiaries/create?lang=en')->assertOk()->assertSee('Test Sector')
            ->assertSee('data-parent="'.$neighborhood->id.'"', false);
        $data = ['full_name_en'=>'Path Fixture','national_id'=>'000000111'];
        $this->postJson('/admin/beneficiaries', $data + ['geo_path'=>[$city->id,$sector->id]])->assertUnprocessable();
        $this->post('/admin/beneficiaries', $data + ['geo_path'=>[$city->id,$neighborhood->id,$sector->id], 'address_line'=>'Synthetic'])
            ->assertSessionHasNoErrors();
        $person = Beneficiary::where('national_id','000000111')->firstOrFail();
        $this->assertSame($sector->id, $person->override_area_id);
        $this->get("/admin/beneficiaries/{$person->id}?lang=en")->assertOk()
            ->assertSee('Test City › Test Neighborhood › Test Sector › Synthetic');
        $this->put("/admin/geo/areas/{$neighborhood->id}", ['name'=>$neighborhood->name,'name_en'=>'Renamed','level'=>'neighborhood','is_active'=>0])
            ->assertSessionHasNoErrors();
        $this->get('/admin/beneficiaries/create')->assertOk()->assertDontSee('Test Sector');
        $this->get("/admin/beneficiaries/{$person->id}/edit")->assertOk()->assertSee('Test Sector');
        $this->assertSame($sector->id,$person->refresh()->override_area_id);
    }

    public function test_geography_questions_use_configured_locations_and_snapshot_labels(): void
    {
        $city = $this->area('مدينة اختبار','Field City','city');
        $place = $this->area('حي اختبار','Field District','neighborhood',$city);
        $this->post('/admin/forms/edit', ['title' => 'Place Test', 'fields' => [
            ['label' => 'Location', 'type' => 'geography', 'required' => 1],
        ]])->assertSessionHasNoErrors();
        $id = DB::table('collection_forms')->value('id');
        $this->post("/admin/forms/{$id}/transition", ['status' => 'published'])->assertSessionHasNoErrors();
        $this->get("/forms/{$id}?lang=en")->assertOk()->assertSee('Field District')->assertSee('name="answers[q1][]"', false);
        $this->postJson("/forms/{$id}", ['revision' => 1, 'answers' => ['q1' => [$place->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.q1');
        $this->post("/forms/{$id}", ['revision' => 1, 'answers' => ['q1' => [$city->id, $place->id]]])
            ->assertSessionHasNoErrors();
        $saved = json_decode(DB::table('collection_submissions')->value('answers'), true)['q1'];
        $this->assertSame($place->id, $saved['id']);
        $this->assertSame('Field City › Field District', $saved['label']);
    }

    public function test_bilingual_excel_validation_and_import_with_text_ids(): void
    {
        Storage::fake('local');
        $city = $this->area('مدينة أ','City A','city');
        $district = $this->area('حي أ','Neighborhood A','neighborhood',$city);
        $area = $this->area('منطقة أ','Area A','area',$district);
        $other = $this->area('مدينة ب','City B','city');
        $this->area('حي ب','Neighborhood B','neighborhood',$other);
        $this->get('/admin/imports/workbook?lang=en')->assertOk()->assertDownload();

        foreach (['en'=>true,'ar'=>false] as $language => $english) {
            $name = "template-{$language}.xlsx";
            $file = Storage::disk('local')->path($name);
            FamilyWorkbook::writeTemplate($file, $english, $this->org->id);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($file));
            $book = $zip->getFromName('xl/workbook.xml');
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $children = $zip->getFromName('xl/worksheets/sheet2.xml');
            $references = $zip->getFromName('xl/worksheets/sheet3.xml');
            $this->assertStringContainsString('state="hidden"', $book);
            $this->assertStringContainsString('rightToLeft="'.($english ? 'false' : 'true').'"', $sheet);
            $this->assertStringContainsString('state="frozen"', $children);
            $this->assertStringContainsString('autoFilter ref="A3:N100003"', $sheet);
            $this->assertStringContainsString('sqref="H4:H100003"', $sheet);
            $this->assertStringContainsString('$F4', $sheet);
            $this->assertStringContainsString('$G4', $sheet);
            $this->assertStringContainsString($english ? 'Neighborhood B' : 'حي ب', $references);
            $this->assertStringContainsString('numFmtId="49"', $zip->getFromName('xl/styles.xml'));
            $this->assertStringContainsString('OHON_N1', $book);
            $this->assertStringContainsString('OHON_N2', $book);
            $data = $english
                ? ['1','000000123','Sample Four Part Name','Single','','City A','Neighborhood A','Area A']
                : ['1','000000124','سجل رباعي عينة طفل','أعزب','','مدينة أ','حي أ','منطقة أ'];
            $row = '';
            foreach ($data as $index => $value) {
                if ($index === 0) { continue; }
                $column = chr(65+$index);
                $row .= '<c r="'.$column.'4" t="inlineStr"><is><t>'.htmlspecialchars($value, ENT_XML1).'</t></is></c>';
            }
            $filled=preg_replace_callback('/(<row r="4"[^>]*>.*?)(<\/row>)/s',fn ($parts)=>$parts[1].$row.$parts[2],$sheet,1);
            $zip->addFromString('xl/worksheets/sheet1.xml',$filled);
            $zip->close();
            $parsed = iterator_to_array(Spreadsheet::read($file, families: true));
            $this->assertSame(FamilyWorkbook::MAIN, $parsed[3]);
            $this->assertSame($data[1], $parsed[4]['national_id']);
            $imports = app(ImportService::class);
            $batch = $imports->preview($this->org->id,'beneficiaries',$name,$name,$this->admin);
            $imports->confirm($this->org->id,$batch,[],$this->admin);
            $this->assertDatabaseHas('beneficiaries', ['national_id'=>$data[1],'override_area_id'=>$area->id]);
        }
    }
}
