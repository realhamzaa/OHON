<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Imports\Services\FamilyWorkbook;
use App\Modules\Imports\Services\ImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class SystemSimplificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'Relief Test', 'slug' => 'relief']);
        $this->admin = $this->employee('admin');
    }

    private function employee(string $role, ?Center $center = null): User
    {
        $user = User::factory()->create();
        Membership::create([
            'user_id' => $user->id,
            'organization_id' => $this->org->id,
            'role_id' => RoleTemplates::ensure($this->org->id, $role)->id,
            'center_id' => $center?->id,
        ]);

        return $user;
    }

    private function person(string $nationalId, ?string $status = null): Beneficiary
    {
        return Beneficiary::create([
            'organization_id' => $this->org->id, 'national_id' => $nationalId,
            'full_name' => 'Synthetic Family Test '.$nationalId,
            'beneficiary_number' => 'TEST-'.$nationalId, 'marital_status' => $status,
        ]);
    }

    public function test_family_from_beneficiary_preserves_kinships_and_prevents_a_married_member_joining_the_father(): void
    {
        $father = $this->person('000000001');
        $mother = $this->person('000000002');
        $child = $this->person('000000003', 'married');
        $this->actingAs($this->admin)->get("/admin/beneficiaries/{$child->id}?lang=en")->assertOk()->assertSee('Family');
        $this->post("/admin/beneficiaries/{$father->id}/family")->assertRedirect();
        $this->post("/admin/beneficiaries/{$child->id}/family/kinship", ['kind' => 'father', 'national_id' => $father->national_id])->assertSessionHasNoErrors();
        $this->post("/admin/beneficiaries/{$child->id}/family/kinship", ['kind' => 'mother', 'national_id' => $mother->national_id])->assertSessionHasNoErrors();
        $this->postJson("/admin/beneficiaries/{$father->id}/family/member", ['national_id' => $child->national_id])->assertUnprocessable();
        $this->postJson("/admin/beneficiaries/{$father->id}/family/kinship", ['kind' => 'father', 'national_id' => $child->national_id])->assertUnprocessable();
        $this->post("/admin/beneficiaries/{$child->id}/family")->assertRedirect();
        $this->assertTrue($child->currentMembership()->firstOrFail()->is_head);
        $this->assertNotSame($father->currentMembership()->value('household_id'), $child->currentMembership()->value('household_id'));
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'relative_id' => $mother->id, 'kind' => 'mother']);
    }

    public function test_workbook_preserves_leading_zeros_and_resolves_parents_on_both_sheets_after_confirmation(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin);
        $this->get('/admin/imports/workbook?lang=en')->assertOk()->assertDownload();
        $path = 'fixture.xlsx';
        $writer = new Writer();
        $writer->openToFile(Storage::disk('local')->path($path));
        $writer->addRow(Row::fromValues(array_map(fn ($key) => FamilyWorkbook::LABELS[$key][0], FamilyWorkbook::MAIN)));
        $writer->addRow(Row::fromValues(['B1','000001001','Adam Sample Test One','married',null,null,null,null,null,null,'000001002','000009999']));
        for ($i = 1; $i <= 1600; $i++) {
            $writer->addRow(Row::fromValues(['F'.$i, (string) (500000000 + $i), 'Large Synthetic Record '.$i]));
        }
        $writer->addRow(Row::fromValues(['B2','000001002','Eve Sample Test Two','married']));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(array_map(fn ($key) => FamilyWorkbook::LABELS[$key][1], FamilyWorkbook::CHILDREN)));
        $writer->addRow(Row::fromValues(['C1','000001003','Child Sample Test Three','2019-05-22','000001001','000001002']));
        $writer->addRow(Row::fromValues(['C2','000001003','Duplicate Child Test Four']));
        $writer->close();

        $imports = app(ImportService::class);
        $batch = $imports->preview($this->org->id, 'beneficiaries', $path, $path, $this->admin);
        $this->assertDatabaseCount('beneficiaries', 0);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch, 'source_sheet' => 'children', 'source_line' => 3, 'status' => 'duplicate_in_file']);
        $this->get("/admin/imports/{$batch}?lang=en")->assertOk()->assertSee('Missing parents');
        $imports->confirm($this->org->id, $batch, [], $this->admin);
        $child = Beneficiary::where('national_id', '000001003')->firstOrFail();
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'kind' => 'father']);
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'kind' => 'mother']);
        $this->assertDatabaseCount('beneficiary_kinships', 4);
        $this->assertDatabaseCount('beneficiaries', 1603);
        $this->assertDatabaseCount('households', 0);
    }

    public function test_workbook_reports_existing_conflicts_and_requires_approval_to_change_a_record(): void
    {
        Storage::fake('local');
        $child = $this->person('000000101');
        $father = $this->person('000000102');
        $other = $this->person('000000103');
        $mother = $this->person('000000106');
        app(\App\Modules\Beneficiaries\Services\KinshipService::class)->link($child, $father, 'father', $this->admin);

        $path = 'review.xlsx';
        $writer = new Writer();
        $writer->openToFile(Storage::disk('local')->path($path));
        $writer->addRow(Row::fromValues(FamilyWorkbook::MAIN));
        $writer->addNewSheetAndMakeItCurrent();
        $writer->addRow(Row::fromValues(FamilyWorkbook::CHILDREN));
        $writer->addRow(Row::fromValues(['1', $child->national_id, 'Approved Updated Sample Name', null, $other->national_id, $mother->national_id]));
        $writer->addRow(Row::fromValues(['2', '000000104', 'Invalid Self Parent Sample', null, '000000104']));
        $writer->addRow(Row::fromValues(['3', '000000105', 'Another Child Sample Name', null, $father->national_id]));
        $writer->close();

        $imports = app(ImportService::class);
        $batch = $imports->preview($this->org->id, 'beneficiaries', $path, $path, $this->admin);
        $row = DB::table('import_rows')->where('import_batch_id', $batch)->where('national_id', $child->national_id)->first();
        $this->assertNotNull($row->relationship_issue);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch, 'national_id' => '000000104', 'status' => 'invalid']);
        $imports->confirm($this->org->id, $batch, [], $this->admin);
        $this->assertStringStartsWith('Synthetic', $child->refresh()->full_name);
        $this->assertDatabaseHas('beneficiary_kinships', ['relative_id' => $father->id, 'kind' => 'father']);
        $batch = $imports->preview($this->org->id, 'beneficiaries', $path, $path, $this->admin);
        $approval = DB::table('import_rows')->where('import_batch_id', $batch)->where('national_id', $child->national_id)->value('id');
        $imports->confirm($this->org->id, $batch, [$approval], $this->admin);
        $this->assertSame('Approved Updated Sample Name', $child->refresh()->full_name);
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'relative_id' => $father->id, 'kind' => 'father']);
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'relative_id' => $mother->id, 'kind' => 'mother']);
        $this->assertStringContainsString('000000104', $imports->errorReport($this->org->id, $batch));
    }

    public function test_published_form_validates_answers_and_preserves_the_approved_revision(): void
    {
        $formData = [
            'title' => 'Needs intake', 'title_en' => 'Needs intake', 'anonymous' => 1,
            'fields' => [
                ['label' => 'Name', 'type' => 'text', 'required' => 1],
                ['label' => 'Need', 'type' => 'select', 'options' => "Food\nWater"],
            ],
        ];
        $this->actingAs($this->admin)->post('/admin/forms/edit', $formData)->assertRedirect();
        $form = DB::table('collection_forms')->first();
        $id = $form->id;
        $this->get("/admin/forms/edit/{$id}?lang=en")->assertOk();
        $this->get("/admin/forms/{$id}/preview?lang=en")->assertOk()->assertSee('Needs intake');
        $this->get("/forms/{$id}")->assertNotFound();
        $this->post("/admin/forms/{$id}/transition", ['status' => 'published'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->get("/forms/{$id}?lang=en")->assertOk()->assertSee('Needs intake');
        $this->postJson("/forms/{$id}", ['revision' => 1, 'answers' => ['q2' => 'fake']])
            ->assertUnprocessable()->assertJsonValidationErrors(['answers.q1', 'answers.q2']);
        $this->post("/forms/{$id}", ['revision' => 1, 'answers' => ['q1' => 'Sample person', 'q2' => '0']])->assertRedirect();
        $submission = DB::table('collection_submissions')->first();
        $this->assertNull($submission->submitted_by);
        $this->actingAs($this->admin)->get("/admin/forms/{$id}/submissions")->assertOk()->assertSee('Sample person');
        $this->post("/admin/forms/{$id}/submissions/{$submission->id}", ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->get("/admin/forms/{$id}/export")->assertOk()->assertDownload();
        $this->post("/admin/forms/{$id}/transition", ['status' => 'paused'])->assertSessionHasNoErrors();
        $formData['fields'][1]['label'] = 'Changed label';
        $this->post("/admin/forms/edit/{$id}", $formData)->assertRedirect();
        $this->assertSame('Need', json_decode(DB::table('collection_submissions')->value('fields'), true)[1]['label']);
        $this->assertDatabaseHas('collection_submissions', ['id' => $submission->id, 'status' => 'approved', 'revision' => 1]);
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_incident_attachment_history_and_notes_obey_center_permissions(): void
    {
        Storage::fake('local');
        $center = Center::create(['organization_id' => $this->org->id, 'name' => 'North', 'code' => 'N']);
        $other = Center::create(['organization_id' => $this->org->id, 'name' => 'South', 'code' => 'S']);
        $reporter = $this->employee('distribution_clerk', $center);
        $unrelated = $this->employee('distribution_clerk', $other);
        $data = ['title' => 'Stock count discrepancy', 'description' => 'Synthetic test only.', 'category' => 'inventory', 'priority' => 'high'];
        $this->actingAs($reporter)->get('/incidents/create?lang=en')->assertOk();
        $this->post('/incidents', $data + ['center_id' => $other->id])->assertForbidden();
        $this->post('/incidents', $data + [
            'center_id' => $center->id,
            'attachment' => UploadedFile::fake()->createWithContent('sample.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertRedirect();
        $id = DB::table('operation_incidents')->value('id');
        $this->actingAs($unrelated)->get("/incidents/{$id}")->assertNotFound();
        $this->get("/incidents/{$id}/attachment")->assertNotFound();
        $this->actingAs($reporter)->get("/incidents/{$id}/attachment")->assertOk()->assertDownload();
        $this->patch("/incidents/{$id}", ['status' => 'under_review'])->assertForbidden();
        $this->actingAs($this->admin)->patch("/incidents/{$id}", [
            'status' => 'under_review', 'assignee_id' => $reporter->id, 'internal_note' => 'Restricted inventory note',
        ])->assertSessionHasNoErrors();
        $this->patchJson("/incidents/{$id}", ['status' => 'resolved'])->assertUnprocessable()->assertJsonValidationErrors('resolution');
        $this->patch("/incidents/{$id}", ['status' => 'resolved', 'resolution' => 'Verified stock balance'])->assertSessionHasNoErrors();
        $this->patch("/incidents/{$id}", ['status' => 'closed'])->assertSessionHasNoErrors();
        $this->get("/incidents/{$id}")->assertOk()->assertSee('Restricted inventory note');
        $this->actingAs($reporter)->get("/incidents/{$id}")->assertOk()->assertSee('Verified stock balance')->assertDontSee('Restricted inventory note');
    }

    public function test_only_organization_manager_can_edit_the_profile(): void
    {
        $this->actingAs($this->admin)->get('/admin/organization?lang=en')->assertOk()->assertSee('Organization settings');
        $this->put('/admin/organization', ['name' => 'Updated organization', 'email' => 'relief@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('organizations', ['id' => $this->org->id, 'name' => 'Updated organization']);
        $this->actingAs($this->employee('data_entry'))->put('/admin/organization', ['name' => 'Forbidden'])->assertForbidden();
    }
}
