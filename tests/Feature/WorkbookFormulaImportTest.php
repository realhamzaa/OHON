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
use App\Modules\Imports\Services\FamilyWorkbook;
use App\Modules\Imports\Services\ImportErrorWorkbook;
use App\Modules\Imports\Services\Spreadsheet;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

class WorkbookFormulaImportTest extends TestCase
{
    use RefreshDatabase;

    private const XML = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Queue::fake();
        $this->organization = Organization::create(['name' => 'Workbook fixture', 'slug' => 'workbook-fixture']);
        $user = User::factory()->create();
        Membership::create(['organization_id' => $this->organization->id, 'user_id' => $user->id,
            'role_id' => RoleTemplates::ensure($this->organization->id, 'admin')->id]);
        $this->actingAs($user);
    }

    private function download(string $locale = 'ar'): string
    {
        $response = $this->get('/admin/imports/workbook?lang='.$locale)->assertOk()->assertDownload('ohon-beneficiaries.xlsx');
        $path = Storage::disk('local')->path('workbook.xlsx');
        file_put_contents($path, $response->streamedContent());

        return $path;
    }

    private function upload(string $path): object
    {
        $response = $this->post('/admin/imports', [
            'type' => 'beneficiaries', 'file' => new UploadedFile($path, 'fixture.xlsx', test: true),
        ])->assertRedirect();
        $id = basename($response->headers->get('Location'));
        Queue::assertPushedOn('imports', PrepareImport::class, fn ($job) => $job->batch === $id);
        app()->call([(new PrepareImport($this->organization->id, $id)), 'handle']);

        return DB::table('import_batches')->where('id', $id)->sole();
    }

    /**
     * Populate downloaded fixtures directly in the XLSX package, without opening
     * Excel or recalculating/resaving the original workbook.
     */
    private function cells(string $path, int $sheet, array $edits): void
    {
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($path));
        $part = "xl/worksheets/sheet{$sheet}.xml";
        $doc = new DOMDocument;
        $this->assertTrue($doc->loadXML($archive->getFromName($part), LIBXML_NONET));
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('x', self::XML);
        foreach ($edits as $address => $value) {
            $line = (int) substr($address, strcspn($address, '0123456789'));
            $row = $xpath->query('//x:row[@r="'.$line.'"]')->item(0);
            $this->assertInstanceOf(DOMElement::class, $row);
            $cell = $xpath->query('x:c[@r="'.$address.'"]', $row)->item(0);
            if (! $cell) {
                $cell = $doc->createElementNS(self::XML, 'c');
                $cell->setAttribute('r', $address);
                $row->appendChild($cell);
            }
            while ($cell->firstChild) {
                $cell->removeChild($cell->firstChild);
            }
            $cell->removeAttribute('t');
            if (is_array($value)) {
                $formula = $doc->createElementNS(self::XML, 'f');
                foreach ($value['attributes'] ?? [] as $key => $attribute) {
                    $formula->setAttribute($key, $attribute);
                }
                $formula->appendChild($doc->createTextNode($value['formula']));
                $cell->appendChild($formula);
                $cell->appendChild($doc->createElementNS(self::XML, 'v', $value['cache'] ?? '1'));
            } elseif (is_int($value)) {
                $cell->appendChild($doc->createElementNS(self::XML, 'v', (string) $value));
            } else {
                $cell->setAttribute('t', 'inlineStr');
                $string = $doc->createElementNS(self::XML, 'is');
                $text = $doc->createElementNS(self::XML, 't');
                $text->appendChild($doc->createTextNode($value));
                $string->appendChild($text);
                $cell->appendChild($string);
            }
        }
        $this->assertTrue($archive->addFromString($part, $doc->saveXML()));
        $this->assertTrue($archive->close());
    }

    public function test_untouched_download_previews_as_an_empty_template_with_static_serials(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $path = $this->download($locale);
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($path));
            foreach ([1, 2] as $sheet) {
                $xml = $archive->getFromName("xl/worksheets/sheet{$sheet}.xml");
                $this->assertMatchesRegularExpression('/<c r="A4"[^>]*><v>1<\/v><\/c>/', $xml);
                $this->assertMatchesRegularExpression('/<c r="A5"[^>]*><v>2<\/v><\/c>/', $xml);
                $this->assertStringNotContainsString('<f>', $xml);
            }
            $this->assertStringContainsString('state="hidden"', $archive->getFromName('xl/workbook.xml'));
            $this->assertStringContainsString('<dataValidations', $archive->getFromName('xl/worksheets/sheet1.xml'));
            $archive->close();

            $batch = $this->upload($path);
            $this->assertSame('preview', $batch->status);
            $this->assertDatabaseCount('import_rows', 0);
            $this->get('/admin/imports/'.$batch->id.'?lang=en')->assertOk()->assertSee('The template is valid and has no data to import.');
        }
    }

    public function test_both_sheets_accept_separate_names_without_column_c(): void
    {
        $path = $this->download('en');
        $this->cells($path, 1, ['B5' => '000040091', 'M5' => 'عمر سامي اختبار', 'N5' => 'Omar Sami Test']);
        $this->cells($path, 2, ['B9' => '000040092', 'G9' => 'حسن عمر اختبار', 'H9' => 'Hasan Omar Test', 'E9' => '000040091']);
        $batch = $this->upload($path);
        $this->post('/admin/imports/'.$batch->id.'/confirm')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('beneficiaries', ['national_id' => '000040091', 'full_name_ar' => 'عمر سامي اختبار', 'full_name_en' => 'Omar Sami Test']);
        $this->assertDatabaseHas('beneficiaries', ['national_id' => '000040092', 'full_name_ar' => 'حسن عمر اختبار', 'full_name_en' => 'Hasan Omar Test']);
    }

    public function test_filled_official_download_previews_and_confirms_both_sheets_and_retries_without_duplicates(): void
    {
        $path = $this->download();
        $this->cells($path, 1, [
            'B5' => '000050001', 'C5' => 'Fixture Father Example', 'D5' => 'متزوج', 'K5' => '000050002',
            'B8' => '000050002', 'C8' => 'Fixture Mother Example',
        ]);
        $this->cells($path, 2, ['B9' => '000050003', 'C9' => 'Fixture Child Example', 'D9' => '2015-03-09', 'E9' => '000050001']);
        $batch = $this->upload($path);
        $this->assertSame('preview', $batch->status);
        $this->assertDatabaseCount('beneficiaries', 0);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch->id, 'source_line' => 5, 'serial_number' => '2', 'national_id' => '000050001', 'status' => 'new']);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch->id, 'source_line' => 9, 'original_sheet' => 'أبناء', 'national_id' => '000050003', 'status' => 'new']);
        $this->post('/admin/imports/'.$batch->id.'/confirm')->assertSessionHasNoErrors();

        $father = Beneficiary::where('national_id', '000050001')->sole();
        $mother = Beneficiary::where('national_id', '000050002')->sole();
        $child = Beneficiary::where('national_id', '000050003')->sole();
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'relative_id' => $father->id, 'kind' => 'father']);
        $this->assertDatabaseHas('beneficiary_kinships', ['beneficiary_id' => $child->id, 'relative_id' => $mother->id, 'kind' => 'mother']);
        $this->assertSame('2015-03-09', $child->date_of_birth->toDateString());
        $repeat = $this->upload($path);
        $this->post('/admin/imports/'.$repeat->id.'/confirm')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('beneficiaries', 3);
        $this->assertDatabaseCount('beneficiary_kinships', 4);
    }

    public function test_serial_formulas_and_repeated_serial_values_are_metadata_even_in_legacy_templates(): void
    {
        $legacy = Storage::disk('local')->path('legacy.xlsx');
        $writer = new Writer;
        $writer->openToFile($legacy);
        $writer->getCurrentSheet()->setName('Legacy Beneficiaries');
        $headers = FamilyWorkbook::LEGACY_MAIN;
        [$headers[0],$headers[2]] = [$headers[2], $headers[0]];
        $writer->addRow(Row::fromValues($headers));
        $writer->addRow(new Row([
            Cell::fromValue('Legacy Name One'),
            Cell::fromValue('000051001'),
            new FormulaCell('=ROW()-1', null, 1),
        ]));
        $writer->addRow(Row::fromValues(['Legacy Name Two', '000051002', '2']));
        $writer->addRow(Row::fromValues(['Legacy Name Three', '000051003', '2']));
        $writer->addNewSheetAndMakeItCurrent()->setName('Children');
        $writer->addRow(Row::fromValues(FamilyWorkbook::LEGACY_CHILDREN));
        $writer->close();
        $batch = $this->upload($legacy);
        $this->assertSame('preview', $batch->status);
        $this->assertSame(3, DB::table('import_rows')->where('import_batch_id', $batch->id)->where('status', 'new')->count());
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $batch->id, 'source_line' => 2, 'serial_number' => '1', 'national_id' => '000051001']);

        $official = $this->download();
        $this->cells($official, 1, [
            'A4' => ['formula' => 'IF(COUNTA(B4:L4)=0,"",ROW()-3)', 'attributes' => ['t' => 'shared', 'ref' => 'A4:A5', 'si' => '0']],
            'A5' => ['formula' => '', 'attributes' => ['t' => 'shared', 'si' => '0']],
            'B5' => '000051004', 'C5' => 'Shared Formula Fixture',
        ]);
        $this->cells($official, 2, [
            'A6' => ['formula' => 'ROW()*2'], 'B6' => '000051005', 'C6' => 'Child Serial Fixture', 'E6' => '000051004',
        ]);
        $shared = $this->upload($official);
        $this->assertSame('preview', $shared->status);
        $this->assertSame(2, DB::table('import_rows')->where('import_batch_id', $shared->id)->where('status', 'new')->count());
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $shared->id, 'source_line' => 5, 'serial_number' => '2', 'national_id' => '000051004']);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $shared->id, 'source_line' => 6, 'serial_number' => '3', 'national_id' => '000051005']);
    }

    public function test_data_formulas_reject_only_their_rows_and_report_exact_locations_in_both_languages(): void
    {
        $path = $this->download();
        $this->cells($path, 1, [
            'B5' => ['formula' => '500000'], 'C5' => 'Formula ID Fixture',
            'B11' => '000052001', 'C11' => ['formula' => '1+1'],
            'B13' => '000052004', 'C13' => 'Control Fixture',
        ]);
        $this->cells($path, 2, [
            'B10' => '000052002', 'C10' => 'Formula Birth Fixture', 'D10' => ['formula' => 'DATE(2014,3,10)', 'cache' => '41708'],
            'B12' => '000052003', 'C12' => 'Formula Parent Fixture', 'E12' => ['formula' => '52004'],
        ]);
        $batch = $this->upload($path);
        $this->assertSame('preview', $batch->status);
        foreach (['B5' => ['المستفيدون', 5, 'national_id'], 'C11' => ['المستفيدون', 11, 'full_name'],
            'D10' => ['أبناء', 10, 'date_of_birth'], 'E12' => ['أبناء', 12, 'father_national_id']] as $cell => [$sheet,$row,$field]) {
            $record = DB::table('import_rows')->where('import_batch_id', $batch->id)->where('original_sheet', $sheet)->where('source_line', $row)->sole();
            $this->assertSame('invalid', $record->status);
            $issue = json_decode($record->data, true)['formula_cells'][0];
            $this->assertSame($field, $issue['field']);
            $this->assertSame($cell, $issue['cell']);
        }
        $url = '/admin/imports/'.$batch->id;
        $this->get($url.'?lang=ar')->assertOk()->assertSee('صف Excel 10')->assertSee('تاريخ الميلاد')->assertSee('D10')
            ->assertSee('استبدل المعادلة')->assertDontSee('DATE(2014,3,10)');
        $this->get($url.'?lang=en')->assertOk()->assertSee('Excel row 11')->assertSee('Full Name (Four Parts)')
            ->assertSee('C11')->assertSee('Replace the formula');
        $report = Storage::disk('local')->path('error-details.xlsx');
        app(ImportErrorWorkbook::class)->write($this->organization->id, $batch->id, $report);
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($report));
        $this->assertStringContainsString('D10', $archive->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringNotContainsString('DATE(2014,3,10)', $archive->getFromName('xl/worksheets/sheet1.xml'));
        $archive->close();
        $this->post($url.'/confirm')->assertSessionHasNoErrors();
        $this->assertSame('000052004', Beneficiary::sole()->national_id);
    }

    public function test_literal_changes_still_require_explicit_selection_in_preview(): void
    {
        $person = app(BeneficiaryService::class)->create($this->organization->id, [
            'national_id' => '000053001', 'full_name_en' => 'Previously Recorded Name',
        ]);
        $path = $this->download();
        $this->cells($path, 1, ['A7' => ['formula' => 'ROW()'], 'B7' => '000053001', 'C7' => 'Updated Fixture Name']);
        $initial = $this->upload($path);
        $this->assertDatabaseHas('import_rows', ['import_batch_id' => $initial->id, 'status' => 'exists_diff', 'source_line' => 7]);
        $this->post('/admin/imports/'.$initial->id.'/confirm')->assertSessionHasNoErrors();
        $this->assertSame('Previously Recorded Name', $person->fresh()->full_name);

        $again = $this->upload($path);
        $row = DB::table('import_rows')->where('import_batch_id', $again->id)->sole();
        $this->post('/admin/imports/'.$again->id.'/confirm', ['update' => [$row->id]])->assertSessionHasNoErrors();
        $this->assertSame('Updated Fixture Name', $person->fresh()->full_name);
    }

    public function test_repairs_numeric_and_text_dates_and_reviews_ambiguous_dates_and_identity_matches(): void
    {
        $existing = app(BeneficiaryService::class)->create($this->organization->id, [
            'national_id' => '000050011', 'full_name_ar' => 'أحمد محمود علي حسن', 'date_of_birth' => '2006-04-03', 'phone' => '0591234567',
        ]);
        $path = $this->download();
        $this->cells($path, 1, [
            'B4' => 901000021, 'C4' => 'محمد   أحمد علي', 'J4' => 38810,
            'B5' => '000050022', 'C5' => 'أحمد محمود علي حسن', 'E5' => '0591234567', 'J5' => '03/04/2006',
            'B6' => '000050011', 'C6' => 'أحمد محمود علي حسن', 'J6' => '19-08-2006',
            'B7' => '000050022', 'C7' => 'شخص آخر افتراضي', 'J7' => '2006-04-28',
            'B8' => '000050028', 'C8' => 'اسم واحد',
        ]);
        $this->cells($path, 2, ['B4' => '000050034', 'C4' => 'لينا سامر علي', 'D4' => '2015/5/9', 'E4' => 901000021]);
        $batch = $this->upload($path);
        $row = fn (int $line) => DB::table('import_rows')->where('import_batch_id', $batch->id)->where('source_sheet', 'beneficiaries')->where('source_line', $line)->sole();
        $this->assertSame('new', $row(4)->status);
        $normalized = json_decode($row(4)->data, true);
        $this->assertSame('901000021', $row(4)->national_id);
        $this->assertSame('محمد أحمد علي', $normalized['full_name']);
        $this->assertSame('2006-04-03', $normalized['date_of_birth']);
        $this->assertSame('needs_repair', $row(5)->status);
        $this->assertSame('exists_diff', $row(6)->status);
        $this->assertSame('needs_repair', $row(8)->status);
        $this->get('/admin/imports/'.$batch->id)->assertOk()->assertSee('03/04/2006')->assertSee('2006-04-03');
        $endpoint = '/admin/imports/'.$batch->id.'/review';
        $this->post($endpoint, ['action' => 'choose_date', 'row' => $row(5)->id, 'value' => '2006-04-03'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('review_match', $row(5)->status);
        $this->assertSame('duplicate_in_file', $row(7)->status);
        $this->get('/admin/imports/'.$batch->id.'?status=review_match')->assertOk()->assertSee('000050011')->assertSee('تاريخ الميلاد مطابق');
        $this->post($endpoint, ['action' => 'distinct', 'row' => $row(5)->id, 'reason' => 'Checked the original IDs'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($endpoint, ['action' => 'skip', 'row' => $row(8)->id])->assertRedirect();
        $this->assertSame('new', $row(5)->status);
        $export = $this->get('/admin/imports/'.$batch->id.'/repaired')->assertOk()->assertDownload('ohon-repaired.xlsx');
        $out = Storage::disk('local')->path('repaired.xlsx');
        file_put_contents($out, $export->streamedContent());
        $exported = iterator_to_array(Spreadsheet::read($out, families: true));
        $this->assertContains('000050034', array_column($exported, 'national_id'));
        $this->assertNotContains('000050028', array_column($exported, 'national_id'));
        $this->post('/admin/exports/import-repaired/'.$batch->id)->assertRedirect('/admin/exports');
        $request = DB::table('export_requests')->where('scope', 'import-repaired')->sole();
        Queue::assertPushedOn('exports', BuildExport::class);
        app()->call([(new BuildExport($request->id)), 'handle']);
        $this->get('/admin/exports/'.$request->id.'/download')->assertOk()->assertDownload('ohon-repaired.xlsx');
        $this->post('/admin/imports/'.$batch->id.'/confirm')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2006-04-03', $existing->fresh()->date_of_birth->toDateString());
        $this->assertDatabaseHas('beneficiaries', ['national_id' => '000050022', 'full_name_ar' => 'أحمد محمود علي حسن']);
        $this->assertDatabaseHas('beneficiaries', ['national_id' => '000050034']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.reviewed', 'subject_id' => $batch->id]);

        $again = $this->download();
        $this->cells($again, 1, ['B4' => '000050011', 'C4' => 'أحمد محمود علي حسن', 'J4' => '03/04/2006']);
        $second = $this->upload($again);
        $this->assertSame(1, json_decode($second->counts, true)['review']['existing']);
        $this->get('/admin/imports/'.$second->id)->assertOk()->assertSee('رقم الهوية موجود في سجل المستفيدين.');
    }

    public function test_central_required_field_marks_workbook_and_controls_preview_until_cell_is_edited(): void
    {
        $this->get('/admin/data-requirements?lang=en')->assertOk()->assertSee('Data requirements');
        $this->put('/admin/data-requirements', ['required' => ['phone'], 'identity_digits' => 9])->assertRedirect()->assertSessionHasNoErrors();
        $path = $this->download();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertMatchesRegularExpression('/<c r="B3" s="(\d+)"[^>]*>.*?<c r="E3" s="\1"/s', $xml);
        $zip->close();
        $this->cells($path, 1, ['B4' => 50041, 'C4' => 'مالك محمد سعيد']);
        $batch = $this->upload($path);
        $row = DB::table('import_rows')->where('import_batch_id', $batch->id)->sole();
        $this->assertSame('needs_repair', $row->status);
        $this->post('/admin/imports/'.$batch->id.'/review', ['action' => 'edit', 'row' => $row->id, 'field' => 'phone', 'value' => '0591234567'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('import_rows', ['id' => $row->id, 'status' => 'new', 'national_id' => '000050041']);
        $this->get('/admin/imports/'.$batch->id)->assertOk()->assertSee('أُكملت الأصفار حسب عدد خانات الهوية المعتمد.');
    }

    public function test_typed_excel_date_and_final_identity_recheck(): void
    {
        $writer = new Writer;
        $path = Storage::disk('local')->path('typed-dates.xlsx');
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(FamilyWorkbook::MAIN));
        $writer->addRow(Row::fromValuesWithStyles(
            [1, '000050051', 'أمينة محمد أحمد', 'single', null, null, null, null, null, new \DateTimeImmutable('2003-08-19')],
            columnStyles: [9 => (new Style)->setFormat('yyyy-mm-dd')],
        ));
        $writer->addNewSheetAndMakeItCurrent()->setName('Children');
        $writer->addRow(Row::fromValues(FamilyWorkbook::CHILDREN));
        $writer->close();
        $batch = $this->upload($path);
        $row = DB::table('import_rows')->where('import_batch_id', $batch->id)->sole();
        $this->assertSame('new', $row->status);
        $data = json_decode($row->data, true);
        $this->assertSame('2003-08-19', $data['date_of_birth']);
        $this->assertSame('date',$data['source']['_cell_types']['date_of_birth']);
        $existing = app(BeneficiaryService::class)->create($this->organization->id,[
            'national_id' => '000050051', 'full_name_ar' => 'اسم مستقل اختبار',
        ]);
        $this->post('/admin/imports/'.$batch->id.'/confirm')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('beneficiaries',1);
        $this->assertSame('اسم مستقل اختبار',$existing->fresh()->full_name_ar);
        $this->assertDatabaseHas('import_rows',['id' => $row->id, 'result' => 'skipped']);
    }
}
