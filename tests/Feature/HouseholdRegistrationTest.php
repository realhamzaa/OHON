<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HouseholdRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): array
    {
        $organization = Organization::create(['name' => 'Demo Organization', 'slug' => Str::random(12)]);
        $user = User::factory()->create();
        Membership::create([
            'user_id' => $user->id, 'organization_id' => $organization->id,
            'role_id' => RoleTemplates::ensure($organization->id, 'admin')->id,
        ]);
        $area = app(AreaService::class)->create($organization->id, 'city', 'مدينة غزة', 'DEMO-GAZA');

        return [$organization, $user, $area];
    }

    public function test_registration_links_an_existing_head_and_keeps_new_members_in_the_household(): void
    {
        [$organization, $user, $area] = $this->organization();
        $head = app(BeneficiaryService::class)->create($organization->id, ['full_name' => 'أمين سلامة', 'national_id' => 'DEMO-H']);
        $this->actingAs($user)->get('/admin/households/register')->assertRedirect('/admin/beneficiaries');
        $this->getJson('/admin/households/people?q=DEMO-H')->assertOk()->assertJsonPath('0.id', $head->id);
        $this->post('/admin/households/register', [
            'code' => 'DEMO-F1', 'name' => 'أسرة سلامة', 'area_id' => $area->id, 'head' => 0,
            'members' => [
                ['kind' => 'existing', 'id' => $head->id],
                ['kind' => 'new', 'full_name' => 'مها سلامة', 'national_id' => 'DEMO-P', 'relationship' => 'ابنة'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $household = Household::where('code', 'DEMO-F1')->firstOrFail();
        $this->assertDatabaseMissing('beneficiaries',['national_id'=>'DEMO-P']);
        $this->assertSame(1, $household->currentMembers()->count());
        $this->assertSame($head->id, $household->currentMembers()->where('is_head', true)->sole()->beneficiary_id);
        $this->assertSame('DEMO-P', $household->currentResidents()->sole()->national_id);
        $this->assertSame($area->id, $household->currentAddress()->sole()->area_id);
        $this->get('/admin/households/'.$household->id)->assertOk()->assertSee('أسرة سلامة');
    }

    public function test_duplicate_identity_and_occupied_membership_roll_back_entire_registration(): void
    {
        [$organization, $user, $area] = $this->organization();
        $data = ['code' => 'DEMO-ROLLBACK', 'area_id' => $area->id, 'head' => 0, 'members' => [
            ['kind' => 'new', 'full_name' => 'أمين سلامة', 'national_id' => 'DEMO-X'],
            ['kind' => 'new', 'full_name' => 'مها سلامة', 'national_id' => ' DEMO-X '],
        ]];
        $this->actingAs($user)->post('/admin/households/register', $data)->assertSessionHasErrors('members.1.national_id');
        $this->assertDatabaseMissing('households', ['code' => 'DEMO-ROLLBACK']);
        $this->assertDatabaseMissing('beneficiaries', ['national_id' => 'DEMO-X']);
        $member = app(BeneficiaryService::class)->create($organization->id, ['full_name' => 'مها سلامة', 'national_id' => 'DEMO-P']);
        $first = app(HouseholdService::class)->create($organization->id, 'DEMO-FIRST');
        app(HouseholdService::class)->addMember($first, $member, true);
        $data['members'][1] = ['kind' => 'existing', 'id' => $member->id];
        $this->post('/admin/households/register', $data)->assertSessionHasErrors('members.1.id');
        $this->assertSame($member->id, $first->currentMembers()->sole()->beneficiary_id);
        $this->assertDatabaseMissing('beneficiaries', ['national_id' => 'DEMO-X']);
    }

    public function test_replacing_the_head_before_transfer_keeps_an_active_head_in_both_households(): void
    {
        [$organization, $user] = $this->organization();
        $s = app(HouseholdService::class);
        $previous = $s->create($organization->id, 'DEMO-PREVIOUS');
        $target = $s->create($organization->id, 'DEMO-TARGET');
        $people = app(BeneficiaryService::class);
        $head = $people->create($organization->id, ['full_name' => 'أمين سلامة', 'national_id' => 'DEMO-HEAD']);
        $other = $people->create($organization->id, ['full_name' => 'مها سلامة', 'national_id' => 'DEMO-OTHER']);
        $s->addMember($previous, $head, true);
        $s->addMember($previous, $other);
        $url = '/admin/households/'.$target->id.'/members';
        $this->actingAs($user)->post($url, ['national_id' => 'DEMO-HEAD'])->assertSessionHasErrors('member');
        $s->setHead($previous, $other, $user);
        $this->post($url, ['national_id' => 'DEMO-HEAD'])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $previous->currentMembers()->where('is_head', true)->sole()->beneficiary_id);
        $this->assertSame($head->id, $target->currentMembers()->where('is_head', true)->sole()->beneficiary_id);
        $this->assertSame(2, $head->hasMany(\App\Modules\Beneficiaries\Models\HouseholdMember::class)->count());
    }

    public function test_area_merge_retains_the_historical_address_and_uses_canonical_area_in_search(): void
    {
        [$organization, $user, $oldArea] = $this->organization();
        $target = app(AreaService::class)->create($organization->id, 'city', 'مدينة غزة - السجل المعتمد', 'DEMO-CANONICAL');
        $person = app(BeneficiaryService::class)->create($organization->id, ['full_name' => 'أمين سلامة', 'national_id' => 'DEMO-A']);
        $households = app(HouseholdService::class);
        $household = $households->create($organization->id, 'DEMO-ADDRESS');
        $households->addMember($household, $person, true);
        $households->changeAddress($household, $oldArea, 'عنوان تجريبي');
        $this->actingAs($user)->post('/admin/geo/areas/'.$oldArea->id.'/merge', ['target_id' => $target->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($oldArea->fresh()->is_active);
        $this->assertSame($oldArea->id, $household->currentAddress()->sole()->area_id);
        $this->get('/admin/beneficiaries?area='.$target->id)->assertOk()->assertSee('أمين سلامة');
    }

    public function test_queued_import_previews_batches_once_and_detects_duplicates(): void
    {
        [$organization, $user] = $this->organization();
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        $lines = array_map(fn ($i) => sprintf('%09d', $i).',أمين سلامة '.$i, range(1, 1600));
        $lines[] = '000001600,اسم مكرر';
        \Illuminate\Support\Facades\Storage::disk('local')->put('imports/demo.csv', "national_id,full_name\n".implode("\n", $lines));
        $imports = app(\App\Modules\Imports\Services\ImportService::class);
        $batch = $imports->queuePreview($organization->id, 'beneficiaries', 'demo.csv', 'imports/demo.csv', $user);
        $this->actingAs($user)->get('/admin/imports/'.$batch)->assertOk()->assertSee('الملف في الطابور');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\PrepareImport::class);
        $job = new \App\Jobs\PrepareImport($organization->id, $batch);
        $job->handle($imports);
        $job->handle($imports);
        $this->assertDatabaseHas('import_batches', ['id' => $batch, 'status' => 'preview']);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch, 'national_id' => '000001600', 'status' => 'duplicate_in_file']);
        $this->assertSame(1601, DB::table('import_rows')->where('import_batch_id', $batch)->count());
        $this->assertSame(0, Beneficiary::count());
        $this->post('/admin/imports/'.$batch.'/confirm')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('import_batches', ['id' => $batch, 'status' => 'confirming']);
        $queued = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\ApplyImport::class)->sole();
        $queued->handle($imports);
        $queued->handle($imports);
        $this->assertDatabaseHas('import_batches', ['id' => $batch, 'status' => 'confirmed']);
        $this->assertSame(1600, Beneficiary::count());
    }

    public function test_xlsx_round_trip_preserves_leading_zeroes_and_text(): void
    {
        [$organization, $user] = $this->organization();
        app(BeneficiaryService::class)->create($organization->id, ['full_name' => '=FORMULA AS TEXT', 'national_id' => '0000123']);
        $export = $this->actingAs($user)->get('/admin/export/beneficiaries?format=xlsx')->assertOk()->streamedContent();
        $directory = sys_get_temp_dir();
        $path = $directory.DIRECTORY_SEPARATOR.'ohon-'.Str::uuid().'.xlsx';
        try {
            file_put_contents($path, $export);
            $rows = array_values(iterator_to_array(\App\Modules\Imports\Services\Spreadsheet::read($path)));
            $this->assertContains('national_id', $rows[0]);
            $this->assertSame('0000123', $rows[1]['national_id']);
            $this->assertSame("'=FORMULA AS TEXT", $rows[1]['full_name']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_registry_filters_and_exports_across_multiple_database_batches(): void
    {
        [$organization, $user] = $this->organization();
        [$foreign] = $this->organization();
        foreach (array_chunk(range(1, 1251), 75) as $chunk) {
            DB::table('beneficiaries')->insert(array_map(fn ($number) => [
                'id' => (string) Str::uuid(), 'organization_id' => $organization->id,
                'beneficiary_number' => sprintf('B-%06d', $number), 'national_id' => 'DEMO-'.$number,
                'full_name' => 'أمين سلامة '.$number, 'phone' => 'DEMO-TEL-'.$number,
            ], $chunk));
        }
        app(BeneficiaryService::class)->create($foreign->id, ['full_name' => 'FOREIGN RECORD', 'national_id' => 'DEMO-1251']);
        $this->actingAs($user)->get('/admin/beneficiaries?field=phone&q=DEMO-TEL-1251')->assertOk()->assertSee('B-001251')->assertDontSee('B-001250');
        $response = $this->get('/admin/export/beneficiaries')->assertOk();
        $csv = $response->streamedContent();
        $this->assertSame(1252, substr_count($csv, "\n"));
        $this->assertStringContainsString('B-001251,DEMO-1251', $csv);
        $this->assertStringNotContainsString('FOREIGN RECORD', $csv);
        $this->assertDatabaseHas('audit_logs', ['organization_id' => $organization->id, 'action' => 'export.requested']);
        $this->get('/admin/imports')->assertOk()->assertSee('سجل طلبات التصدير');
    }

    public function test_married_son_moves_with_linked_family_and_preserves_membership_history(): void
    {
        $org = \App\Modules\Core\Models\Organization::create(['name'=>'Separation fixture','slug'=>'separation-fixture']);
        $people = app(\App\Modules\Beneficiaries\Services\BeneficiaryService::class);
        $households = app(\App\Modules\Beneficiaries\Services\HouseholdService::class);
        $kinship = app(\App\Modules\Beneficiaries\Services\KinshipService::class);
        $father = $people->create($org->id,['national_id'=>'000077701','full_name_en'=>'Grandfather']);
        $son = $people->create($org->id,['national_id'=>'000077702','full_name_en'=>'Father','gender'=>'male']);
        $wife = $people->create($org->id,['national_id'=>'000077703','full_name_en'=>'Mother','gender'=>'female']);
        $daughter = $people->create($org->id,['national_id'=>'000077704','full_name_en'=>'Granddaughter','gender'=>'female']);
        $unrelated = $people->create($org->id,['national_id'=>'000077705','full_name_en'=>'Another relative']);
        $origin = $households->forBeneficiary($father,null);
        foreach ([$son,$wife,$daughter,$unrelated] as $member) {
            $households->addMember($origin,$member);
        }
        $kinship->link($son,$father,'father',null);
        $kinship->link($son,$wife,'spouse',null);
        $kinship->link($daughter,$son,'father',null);
        $resident = $origin->residents()->create(['organization_id'=>$org->id,'national_id'=>'000077706',
            'name'=>'Resident son','relationship'=>'grandson','gender'=>'male','parent_beneficiary_id'=>$son->id]);
        $people->update($son,['marital_status'=>'married']);
        $new = $son->currentMembership()->sole()->household;
        $this->assertNotSame($origin->id,$new->id);
        $this->assertSame($son->id,$new->headMembership()->sole()->beneficiary_id);
        $this->assertSame('wife',$wife->currentMembership()->sole()->relationship);
        $this->assertSame($new->id,$wife->currentMembership()->sole()->household_id);
        $this->assertSame($new->id,$daughter->currentMembership()->sole()->household_id);
        $this->assertSame($origin->id,$unrelated->currentMembership()->sole()->household_id);
        $this->assertSame($father->id,$origin->headMembership()->sole()->beneficiary_id);
        $this->assertNotNull($resident->fresh()->left_at);
        $this->assertSame('son',$new->currentResidents()->sole()->relationship);
        $households->separateIfSharingFather($son->refresh(),null);
        $this->assertSame(1,$new->currentResidents()->count());
    }
}
