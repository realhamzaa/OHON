<?php

namespace Tests\Feature;

use App\Jobs\BuildExport;
use App\Jobs\PrepareImport;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Core\Models\Organization;
use App\Modules\Geo\Services\AreaService;
use App\Modules\Imports\Services\Csv;
use App\Modules\Imports\Services\Spreadsheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BeneficiaryNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_and_household_registration_search_both_names_in_the_same_organization(): void
    {
        [$org, $user] = $this->organization();
        [$other] = $this->organization();
        $people = app(BeneficiaryService::class);
        $people->create($other->id, ['national_id' => '00002', 'full_name_en' => 'Maya Foreign']);
        $this->actingAs($user)->get('/admin/beneficiaries/create?lang=en')->assertOk()->assertSee('Arabic name')->assertSee('English name');
        $this->post('/admin/beneficiaries', ['national_id' => '00001'])->assertSessionHasErrors('full_name_ar');
        $this->post('/admin/beneficiaries', ['national_id' => '00001', 'full_name_ar' => 'مايا سالم', 'full_name_en' => 'Maya Salem'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $maya = Beneficiary::where('organization_id', $org->id)->where('national_id', '00001')->sole();
        $this->assertSame('مايا سالم', $maya->full_name_ar);
        $this->assertSame('Maya Salem', $maya->full_name_en);
        $this->get('/admin/beneficiaries?field=name&q=maya')->assertOk()->assertSee('مايا سالم')->assertDontSee('Maya Foreign');
        $this->get('/admin/beneficiaries?'.http_build_query(['field' => 'name', 'q' => 'مايا']))->assertOk()->assertSee('Maya Salem');
        $this->get('/admin/beneficiaries?field=name&q=ma_a')->assertOk()->assertDontSee('Maya Salem');

        $area = app(AreaService::class)->create($org->id, 'city', 'غزة', 'DEMO-GZA');
        $this->post('/admin/households/register', [
            'code' => 'DEMO-NAMES', 'area_id' => $area->id, 'head' => 0,
            'members' => [
                ['kind' => 'existing', 'id' => $maya->id],
                ['kind' => 'new', 'national_id' => '00003', 'full_name_ar' => 'أمين سالم', 'full_name_en' => 'Amin Salem', 'relationship' => 'son'],
                ['kind' => 'new', 'national_id' => '00004', 'full_name_en' => 'Lina Salem', 'relationship' => 'daughter'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->getJson('/admin/households/people?q=amin')->assertOk()->assertExactJson([]);
        $this->assertDatabaseHas('household_residents', ['organization_id' => $org->id, 'national_id' => '00003', 'name_ar' => 'أمين سالم', 'name_en' => 'Amin Salem']);
        $this->assertDatabaseHas('household_residents', ['organization_id' => $org->id, 'national_id' => '00004', 'name_ar' => null, 'name_en' => 'Lina Salem']);

        $this->put('/admin/beneficiaries/'.$maya->id, ['national_id' => '00001', 'full_name_ar' => 'مايا سالم', 'full_name_en' => 'Maya Saleem'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Maya Salem', $maya->histories()->sole()->old_values['full_name_en']);
        $this->assertSame('مايا سالم', $maya->fresh()->full_name_ar);
    }

    public function test_legacy_and_bilingual_imports_preserve_existing_names_and_export_both_columns(): void
    {
        Storage::fake('local');
        Queue::fake();
        [$org, $user] = $this->organization();
        $people = app(BeneficiaryService::class);
        $legacy = $people->create($org->id, ['national_id' => '000000010', 'full_name' => 'مها Maha']);
        $this->assertNull($legacy->full_name_ar);
        $this->assertNull($legacy->full_name_en);
        $this->actingAs($user)->post('/admin/imports', ['type' => 'beneficiaries', 'file' => UploadedFile::fake()->createWithContent('legacy.csv', "national_id,full_name\n000000011,Legacy English\n")])->assertRedirect();
        $csv = DB::table('import_batches')->where('file_name', 'legacy.csv')->sole();
        $this->post("/admin/imports/{$csv->id}/confirm")->assertSessionHasNoErrors();
        $this->assertDatabaseHas('beneficiaries', ['national_id' => '000000011', 'full_name' => 'Legacy English', 'full_name_en' => 'Legacy English']);

        $file = Storage::disk('local')->path('input.xlsx');
        Spreadsheet::writeXlsx($file, ['national_id', 'full_name', 'full_name_ar', 'full_name_en'], [
            ['000000010', 'مها Maha', 'مها سالم', ''],
            ['000000011', 'Compatibility only', '', 'Edited English'],
            ['000000012', '', 'سما علي', 'Sama Ali'],
            ['000000013', '', '', ''],
        ]);
        $this->post('/admin/imports', ['type' => 'beneficiaries', 'file' => new UploadedFile($file, 'bilingual.xlsx', test: true)])->assertRedirect();
        $import = DB::table('import_batches')->where('file_name', 'bilingual.xlsx')->sole();
        Queue::assertPushedOn('imports', PrepareImport::class);
        app()->call([(new PrepareImport($org->id, $import->id)), 'handle']);
        $diffs = DB::table('import_rows')->where('import_batch_id', $import->id)->where('status', 'exists_diff')->orderBy('line')->get();
        $this->assertCount(2, $diffs);
        $this->assertSame(['full_name_en'], array_keys(json_decode($diffs[1]->diff, true)));
        $this->post("/admin/imports/{$import->id}/confirm", ['update' => $diffs->pluck('id')->all()])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('beneficiaries', ['national_id' => '000000013']);
        $this->assertSame('مها Maha', $legacy->fresh()->full_name);
        $this->assertSame('مها سالم', $legacy->fresh()->full_name_ar);
        $this->assertNull($legacy->fresh()->full_name_en);

        foreach (['csv', 'xlsx'] as $format) {
            $this->post('/admin/exports/beneficiaries', ['format' => $format])->assertRedirect();
            $export = DB::table('export_requests')->where('format', $format)->sole();
            app()->call([(new BuildExport($export->id)), 'handle']);
            $ready = DB::table('export_requests')->where('id', $export->id)->first();
            $this->assertSame('ready', $ready->status);
            $reader = Spreadsheet::read(Storage::disk('local')->path($ready->path));
            $entries = iterator_to_array($reader, false);
            $row = collect(array_slice($entries, 1))->firstWhere('national_id', '000000012');
            $this->assertSame('سما علي', $row['full_name_ar']);
            $this->assertSame('Sama Ali', $row['full_name_en']);
            $this->assertSame('سما علي', $row['full_name']);
        }
        [$header, $rows] = Csv::parse($this->get(route('admin.imports.template'))->assertOk()->getContent());
        $this->assertContains('full_name_en', $header);
        $this->assertSame('اسم المستفيد', $rows[2]['full_name_ar']);
    }

    private function organization(): array
    {
        $org = Organization::create(['name' => 'Synthetic name test organization', 'slug' => Str::random(12)]);
        $user = User::factory()->create();
        Membership::create(['user_id' => $user->id, 'organization_id' => $org->id, 'role_id' => RoleTemplates::ensure($org->id, 'admin')->id]);

        return [$org, $user];
    }
}
