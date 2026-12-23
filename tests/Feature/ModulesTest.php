<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Approvals\Services\ApprovalService;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Beneficiaries\Services\HouseholdService;
use App\Modules\Campaigns\Models\Entitlement;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Campaigns\Services\EntitlementService;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use App\Modules\Distribution\Services\AssignmentService;
use App\Modules\Distribution\Services\DistributionService;
use App\Modules\Geo\Services\AreaService;
use App\Modules\Imports\Services\ImportService;
use App\Modules\Imports\Services\SavedListService;
use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
    }

    private function mkOrg(string $s = 'a'): Organization
    {
        return Organization::create(['name' => $s, 'slug' => $s]);
    }

    private function mkAdmin(Organization $o): User
    {
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, 'admin')->id]);

        return $u;
    }

    private function mkUser(Organization $o, array $perms, string $slug = 'r'): User
    {
        $u = User::factory()->create();
        $role = Role::create(['organization_id' => $o->id, 'name' => $slug, 'slug' => $slug . $u->id]);
        foreach ($perms as $p) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $p])->id);
        }
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => $role->id]);

        return $u;
    }

    private function mkStock(Organization $o): array
    {
        $inv = new InventoryService();
        $w = $inv->createWarehouse($o->id, 'W1', 'W1');
        $i = $inv->createItem($o->id, 'Flour', 'FL', 'kg', 5);

        return [$inv, $w, $i];
    }

    private function readQty(string $batchId): string
    {
        return number_format((float) DB::table('stock_batches')->where('id', $batchId)->value('quantity'), 2, '.', '');
    }

    public function test_fefo_takes_earliest_expiry_first_and_skips_expired(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $late = $inv->receive($o->id, $w, $i, 10, 'LATE', now()->addDays(90)->toDateString(), null);
        $soon = $inv->receive($o->id, $w, $i, 10, 'SOON', now()->addDays(10)->toDateString(), null);
        $none = $inv->receive($o->id, $w, $i, 10, 'NOEXP', null, null);
        $old = $inv->receive($o->id, $w, $i, 10, 'OLD', now()->subDays(2)->toDateString(), null);

        $inv->issue($o->id, $w, $i, 15, null, 'test');
        $this->assertSame('0.00', $this->readQty($soon));
        $this->assertSame('5.00', $this->readQty($late));
        $this->assertSame('10.00', $this->readQty($none)); // no expiry goes last
        $this->assertSame('10.00', $this->readQty($old));  // expired batch is never issued
        $this->assertSame(15 * 100, $inv->available($o->id, $w, $i));
    }

    public function test_stock_cannot_go_negative(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $b = $inv->receive($o->id, $w, $i, 5, 'B', null, null);
        try {
            $inv->issue($o->id, $w, $i, 5.01, null, 'x');
            $this->fail('should refuse');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quantity', $e->errors());
        }
        $this->assertSame('5.00', $this->readQty($b));
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->expectException(ValidationException::class);
        $inv->receive($o->id, $w, $i, -1, 'B', null, null);
    }

    public function test_transfer_keeps_batch_and_expiry_and_reservations_block_issue(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $w2 = $inv->createWarehouse($o->id, 'W2', 'W2');
        $exp = now()->addDays(20)->toDateString();
        $inv->receive($o->id, $w, $i, 10, 'B1', $exp, null);
        $inv->transfer($o->id, $w, $w2, $i, 4, null, 'move');

        $this->assertSame(600, $inv->available($o->id, $w, $i));
        $t = DB::table('stock_batches')->where('warehouse_id', $w2)->first();
        $this->assertSame('B1', $t->batch_no);
        $this->assertSame($exp, substr((string) $t->expires_on, 0, 10));
        $this->assertSame(1, DB::table('stock_movements')->where('type', 'transfer_out')->count());
        $this->assertSame(1, DB::table('stock_movements')->where('type', 'transfer_in')->count());

        $c = (new CampaignService())->create($o->id, 'C', 'C');
        $inv->reserve($o->id, $c->id, $i, $w, 5, null);
        try {
            $inv->reserve($o->id, $c->id, $i, $w, 2, null); // only 1 free
            $this->fail('should refuse');
        } catch (ValidationException) {
        }
        $this->expectException(ValidationException::class);
        $inv->issue($o->id, $w, $i, 2, null, 'x'); // 6 on hand, 5 reserved
    }

    public function test_write_off_needs_reason_and_empties_batch(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $b = $inv->receive($o->id, $w, $i, 3, 'B', null, null);
        try {
            $inv->writeOff($o->id, $b, 'damaged', ' ', null);
            $this->fail('reason required');
        } catch (ValidationException) {
        }
        $inv->writeOff($o->id, $b, 'damaged', 'wet', null);
        $this->assertSame('0.00', $this->readQty($b));
        $this->assertSame('damaged', DB::table('stock_batches')->where('id', $b)->value('status'));
        $this->assertSame('-3.00', number_format((float) DB::table('stock_movements')->where('type', 'damaged')->value('quantity'), 2, '.', ''));
        $this->assertSame(0, $inv->available($o->id, $w, $i));
    }

    public function test_delivery_consumes_stock_and_refuses_when_short(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $areas = new AreaService();
        $city = $areas->create($o->id, 'city', 'City', 'C');
        $center = Center::create(['organization_id' => $o->id, 'name' => 'c1', 'code' => 'C1']);
        $areas->mapCenter($city, $center, true);
        $hs = new HouseholdService();
        $h = $hs->create($o->id, 'H1');
        $hs->addMember($h, (new BeneficiaryService())->create($o->id, ['full_name' => 'A', 'national_id' => '1']), true);
        $hs->changeAddress($h, $city, 'x');

        $cs = new CampaignService();
        $type = $cs->createAidType($o->id, 'Flour', 'FL', 'kg');
        $camp = $cs->create($o->id, 'W', 'W');
        $cs->setAidItem($camp, $type, 'household', 10, 0);
        $cs->transition($camp, 'preparing', $admin);
        (new EntitlementService())->generate($camp);
        (new AssignmentService())->generate($camp);
        $cs->transition($camp, 'approved', $admin);
        $cs->transition($camp, 'active', $admin);

        $inv = new InventoryService();
        $w = $inv->createWarehouse($o->id, 'W1', 'W1', $center->id);
        $item = $inv->createItem($o->id, 'Flour', 'FL', 'kg', 0, $type->id);
        $b = $inv->receive($o->id, $w, $item, 4, 'B', null, null);

        $e = Entitlement::firstOrFail();
        $dist = new DistributionService();
        try {
            $dist->deliver($camp, $e, $center->id, [$type->id => 10], 'k1', null, $admin);
            $this->fail('stock is short');
        } catch (ValidationException $ex) {
            $this->assertArrayHasKey('quantity', $ex->errors());
        }
        $this->assertSame('open', $e->fresh()->status);
        $this->assertSame('4.00', $this->readQty($b));
        $this->assertSame(0, DB::table('distribution_receipts')->count());

        $inv->receive($o->id, $w, $item, 10, 'B', null, null);
        $dist->deliver($camp, $e, $center->id, [$type->id => 10], 'k2', null, $admin);
        $this->assertSame('4.00', $this->readQty($b));
        $this->assertSame('complete', $e->fresh()->status);
        $this->assertSame(1, DB::table('stock_movements')->where('reference_type', 'delivery')->count());
    }

    public function test_adjustment_needs_approval_and_requester_cannot_approve_alone(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $b = $inv->receive($o->id, $w, $i, 10, 'B', null, null);
        $keeper = $this->mkUser($o, ['inventory.manage', 'inventory.view', 'approvals.decide']);
        $boss = $this->mkUser($o, ['approvals.decide']);

        $req = $inv->requestAdjustment($o->id, $b, -3, 'count mismatch', $keeper);
        $this->assertSame('10.00', $this->readQty($b)); // nothing changed yet
        $this->assertSame(1, DB::table('ohon_notifications')->where('user_id', $boss->id)->where('type', 'approval')->count());

        $svc = new ApprovalService();
        try {
            $svc->decide($o->id, $req, 'approve', null, $keeper); // own request
            $this->fail('self approval');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('permission', $e->errors());
        }
        $nobody = $this->mkUser($o, ['inventory.view']);
        try {
            $svc->decide($o->id, $req, 'approve', null, $nobody);
            $this->fail('no permission');
        } catch (ValidationException) {
        }
        $svc->decide($o->id, $req, 'approve', null, $boss);
        $this->assertSame('7.00', $this->readQty($b));
        $this->assertSame('approved', DB::table('approval_requests')->where('id', $req)->value('status'));

        try {
            $svc->decide($o->id, $req, 'approve', null, $boss); // already decided
            $this->fail('twice');
        } catch (ValidationException) {
        }
        $this->assertSame('7.00', $this->readQty($b));
    }

    public function test_rejection_needs_reason_and_changes_nothing(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $b = $inv->receive($o->id, $w, $i, 10, 'B', null, null);
        $keeper = $this->mkUser($o, ['inventory.manage']);
        $boss = $this->mkUser($o, ['approvals.decide']);
        $req = $inv->requestAdjustment($o->id, $b, 5, 'found more', $keeper);
        $svc = new ApprovalService();
        try {
            $svc->decide($o->id, $req, 'reject', '', $boss);
            $this->fail('reason');
        } catch (ValidationException) {
        }
        $svc->decide($o->id, $req, 'reject', 'no evidence', $boss);
        $this->assertSame('10.00', $this->readQty($b));
        $this->assertSame('rejected', DB::table('approval_requests')->where('id', $req)->value('status'));
    }

    public function test_two_step_flow_needs_both_permissions(): void
    {
        $o = $this->mkOrg();
        [$inv, $w, $i] = $this->mkStock($o);
        $b = $inv->receive($o->id, $w, $i, 10, 'B', null, null);
        $keeper = $this->mkUser($o, ['inventory.manage']);
        $s1 = $this->mkUser($o, ['approvals.decide']);
        $s2 = $this->mkUser($o, ['campaigns.approve']);
        $svc = new ApprovalService();
        $svc->configure($o->id, 'stock_adjustment', ['approvals.decide', 'campaigns.approve']);

        $req = $inv->requestAdjustment($o->id, $b, 1, 'fix', $keeper);
        try {
            $svc->decide($o->id, $req, 'approve', null, $s2); // step 1 needs approvals.decide
            $this->fail('wrong step');
        } catch (ValidationException) {
        }
        $svc->decide($o->id, $req, 'approve', null, $s1);
        $this->assertSame('10.00', $this->readQty($b));
        $this->assertSame('pending', DB::table('approval_requests')->where('id', $req)->value('status'));
        $svc->decide($o->id, $req, 'approve', null, $s2);
        $this->assertSame('11.00', $this->readQty($b));
        $this->assertSame(2, DB::table('approval_decisions')->count());
    }

    private function csvFile(string $csv): string
    {
        Storage::disk('local')->put('imports/t.csv', $csv);

        return 'imports/t.csv';
    }

    public function test_import_preview_classifies_and_never_overwrites_silently(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $bs = new BeneficiaryService();
        $same = $bs->create($o->id, ['full_name' => 'Same', 'national_id' => '000000200']);
        $diff = $bs->create($o->id, ['full_name' => 'Old Name', 'national_id' => '000000300', 'phone' => '0591000123']);

        $csv = "national_id,full_name,phone,gender,date_of_birth\n"
            . "000000100,New One,0591000456,male,1990-01-31\n"
            . "000000200,Same,,,\n"
            . "000000300,New Name,0591000123,,\n"
            . "000000100,Dup,,,\n"
            . ",NoId,,,\n"
            . "000000400,,,,\n"
            . "000000500,BadDate,,,31/02/1990\n"
            . "000000600,BadGender,,x,\n";
        $svc = new ImportService();
        $id = $svc->preview($o->id, 'beneficiaries', 't.csv', $this->csvFile($csv), $admin);
        $st = DB::table('import_rows')->where('import_batch_id', $id)->orderBy('line')->pluck('status')->all();
        $this->assertSame(['new', 'exists_same', 'exists_diff', 'duplicate_in_file', 'invalid', 'invalid', 'needs_repair', 'invalid'], $st);
        $this->assertSame(0, \App\Modules\Beneficiaries\Models\Beneficiary::where('national_id', '000000100')->count()); // nothing written by preview
        $this->assertSame('000000100', DB::table('import_rows')->where('import_batch_id', $id)->orderBy('line')->value('national_id')); // leading zero kept

        $res = $svc->confirm($o->id, $id, [], $admin);
        $this->assertSame(1, $res['created']);
        $this->assertSame('Old Name', $diff->fresh()->full_name); // not updated: not ticked
        $this->assertSame('New One', \App\Modules\Beneficiaries\Models\Beneficiary::where('national_id', '000000100')->value('full_name'));

        try {
            $svc->confirm($o->id, $id, [], $admin);
            $this->fail('twice');
        } catch (ValidationException) {
        }

        $errors = $svc->errorReport($o->id, $id);
        $this->assertStringContainsString('duplicate_in_file', $errors);
        $this->assertStringContainsString('invalid', $errors);
    }

    public function test_import_updates_only_ticked_rows(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $diff = (new BeneficiaryService())->create($o->id, ['full_name' => 'Old Name', 'national_id' => '000000300']);
        $svc = new ImportService();
        $id = $svc->preview($o->id, 'beneficiaries', 't.csv', $this->csvFile("national_id,full_name\n000000300,New Name\n"), $admin);
        $row = DB::table('import_rows')->where('import_batch_id', $id)->first();
        $this->assertSame('exists_diff', $row->status);
        $this->assertSame('Old Name', json_decode($row->diff, true)['full_name']['old']);

        $res = $svc->confirm($o->id, $id, [$row->id], $admin);
        $this->assertSame(1, $res['updated']);
        $this->assertSame('New Name', $diff->fresh()->full_name);
        $this->assertSame('Old Name', $diff->histories()->first()->old_values['full_name']); // history kept
    }

    public function test_import_missing_header_and_other_org_are_rejected(): void
    {
        $o = $this->mkOrg();
        $other = $this->mkOrg('b');
        (new BeneficiaryService())->create($other->id, ['full_name' => 'X', 'national_id' => '0900']);
        $svc = new ImportService();
        try {
            $svc->preview($o->id, 'beneficiaries', 't.csv', $this->csvFile("id,name\n1,x\n"), null);
            $this->fail('headers');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        $id = $svc->preview($o->id, 'list', 't.csv', $this->csvFile("national_id\n0900\n"), null);
        $this->assertSame('unmatched', DB::table('import_rows')->where('import_batch_id', $id)->value('status'));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $svc->confirm($other->id, $id, [], null); // batch of another organization
    }

    public function test_windows_1256_and_semicolon_files_are_read(): void
    {
        $o = $this->mkOrg();
        if (! function_exists('iconv')) {
            $this->markTestSkipped('ext-iconv is not enabled');
        }
        $csv = iconv('UTF-8', 'CP1256', "national_id;full_name\n0700;أحمد علي\n");
        $this->assertNotFalse($csv);
        $id = (new ImportService())->preview($o->id, 'beneficiaries', 't.csv', $this->csvFile($csv), null);
        $this->assertSame('أحمد علي', json_decode(DB::table('import_rows')->where('import_batch_id', $id)->value('data'), true)['full_name']);
    }

    public function test_list_import_versions_are_immutable_once_approved(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $bs = new BeneficiaryService();
        $a = $bs->create($o->id, ['full_name' => 'A', 'national_id' => '1']);
        $b = $bs->create($o->id, ['full_name' => 'B', 'national_id' => '2']);
        $imp = new ImportService();
        $id = $imp->preview($o->id, 'list', 'l.csv', $this->csvFile("national_id\n1\n2\n9\n"), $admin);
        $res = $imp->confirm($o->id, $id, [], $admin, 'My list');
        $this->assertSame(2, $res['matched']);
        $this->assertSame(1, $res['skipped']);
        $this->assertSame(1, DB::table('ohon_notifications')->where('type', 'list_conflict')->count());

        $v1 = DB::table('saved_list_versions')->first();
        $this->assertSame('draft', $v1->status);
        $this->assertNotNull($v1->original_file_path);

        $lists = new SavedListService();
        $req = $lists->submit($o->id, $v1->id, $admin);
        $this->assertSame('pending', DB::table('saved_list_versions')->where('id', $v1->id)->value('status'));
        try {
            $lists->addMember($o->id, $v1->id, $a->id);
            $this->fail('pending is frozen');
        } catch (ValidationException) {
        }
        (new ApprovalService())->decide($o->id, $req, 'approve', null, $admin); // admin holds approvals.self_approve
        $this->assertSame('approved', DB::table('saved_list_versions')->where('id', $v1->id)->value('status'));
        try {
            $lists->removeMember($o->id, $v1->id, $a->id);
            $this->fail('approved is frozen');
        } catch (ValidationException) {
        }

        $v2 = $lists->newVersionFrom($o->id, $v1->id, $admin);
        $lists->removeMember($o->id, $v2, $b->id);
        $this->assertSame(2, DB::table('saved_list_members')->where('version_id', $v1->id)->count()); // old version untouched
        $cmp = $lists->compare($o->id, $v1->id, $v2);
        $this->assertSame([$b->id], $cmp['removed']);
        $this->assertSame([], $cmp['added']);
    }

    public function test_rejected_list_goes_back_to_draft(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $boss = $this->mkUser($o, ['approvals.decide']);
        $a = (new BeneficiaryService())->create($o->id, ['full_name' => 'A', 'national_id' => '1']);
        $lists = new SavedListService();
        $l = $lists->create($o->id, 'L', null, $admin);
        $v = $lists->addVersion($o->id, $l, [$a->id], $admin);
        $req = $lists->submit($o->id, $v, $admin);
        (new ApprovalService())->decide($o->id, $req, 'reject', 'wrong people', $boss);
        $this->assertSame('draft', DB::table('saved_list_versions')->where('id', $v)->value('status'));
    }

    public function test_beneficiary_change_approval_applies_update(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        $boss = $this->mkUser($o, ['approvals.decide']);
        $b = (new BeneficiaryService())->create($o->id, ['full_name' => 'Old', 'national_id' => '1']);
        $req = (new ApprovalService())->request($o->id, 'beneficiary_change', ['beneficiary_id' => $b->id, 'changes' => ['full_name' => 'Fixed']], 'typo', $admin);
        $this->assertSame('Old', $b->fresh()->full_name);
        (new ApprovalService())->decide($o->id, $req, 'approve', null, $boss);
        $this->assertSame('Fixed', $b->fresh()->full_name);
    }

    public function test_low_stock_and_expiring_alerts_once_a_day(): void
    {
        $o = $this->mkOrg();
        $admin = $this->mkAdmin($o);
        [$inv, $w, $i] = $this->mkStock($o); // threshold 5
        $inv->receive($o->id, $w, $i, 3, 'B', now()->addDays(5)->toDateString(), null);
        $this->artisan('ohon:stock-alerts')->assertSuccessful();
        $first = DB::table('ohon_notifications')->where('user_id', $admin->id)->count();
        $this->assertSame(2, $first); // low + expiring
        $this->artisan('ohon:stock-alerts')->assertSuccessful();
        $this->assertSame($first, DB::table('ohon_notifications')->where('user_id', $admin->id)->count());
    }

    public function test_pages_render_and_exports_download(): void
    {
        $o = $this->mkOrg();
        $a = $this->mkAdmin($o);
        [$inv, $w, $i] = $this->mkStock($o);
        $inv->receive($o->id, $w, $i, 3, 'B', now()->addDays(5)->toDateString(), $a);
        $ben = (new BeneficiaryService())->create($o->id, ['full_name' => 'Ali', 'national_id' => '0123']);
        $camp = (new CampaignService())->create($o->id, 'W', 'W');
        $lists = new SavedListService();
        $v = $lists->addVersion($o->id, $lists->create($o->id, 'L', null, $a), [$ben->id], $a);

        foreach (['/admin', '/admin/inventory', '/admin/inventory/movements', '/admin/approvals', '/admin/imports', '/admin/lists', "/admin/lists/versions/{$v}",
            '/admin/reports', '/admin/notifications'] as $url) {
            $this->actingAs($a)->get($url)->assertOk();
        }
        foreach (array_keys(\App\Modules\Reports\Services\ReportService::REPORTS) as $key) {
            $this->actingAs($a)->get("/admin/reports/{$key}")->assertOk();
            $this->actingAs($a)->get("/admin/reports/{$key}?format=csv")->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
        $this->actingAs($a)->get('/admin/reports/assistance?national_id=0123')->assertOk();
        $this->assertStringContainsString('0123', $this->actingAs($a)->get('/admin/export/beneficiaries')->assertOk()->streamedContent());
        $this->assertStringContainsString('national_id', $this->actingAs($a)->get("/admin/export/campaign/{$camp->id}")->assertOk()->streamedContent());
        $this->actingAs($a)->get('/admin/imports/template')->assertOk()->assertSee('national_id');
    }

    public function test_upload_preview_confirm_over_http_and_permissions(): void
    {
        $o = $this->mkOrg();
        $a = $this->mkAdmin($o);
        $file = UploadedFile::fake()->createWithContent('b.csv', "national_id,full_name\n000000123,Ali\n");
        $this->actingAs($a)->post('/admin/imports', ['type' => 'beneficiaries', 'file' => $file])->assertRedirect();
        $batch = DB::table('import_batches')->first();
        $this->actingAs($a)->get("/admin/imports/{$batch->id}")->assertOk()->assertSee('000000123');
        $this->actingAs($a)->get("/admin/imports/{$batch->id}/errors")->assertOk();
        $this->actingAs($a)->post("/admin/imports/{$batch->id}/confirm")->assertRedirect();
        $this->assertSame('000000123', \App\Modules\Beneficiaries\Models\Beneficiary::firstOrFail()->national_id);

        $none = $this->mkUser($o, ['campaigns.view']);
        foreach (['/admin/inventory', '/admin/imports', '/admin/lists', '/admin/reports'] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        $this->actingAs($none)->post('/admin/inventory/receive', [])->assertForbidden();
        $this->actingAs($none)->get('/admin/approvals')->assertForbidden();
        $this->actingAs($none)->get("/admin/imports/{$batch->id}")->assertForbidden();

        $other = $this->mkAdmin($this->mkOrg('b'));
        $this->actingAs($other)->get("/admin/imports/{$batch->id}")->assertForbidden();
    }

    public function test_inventory_http_flow_and_warehouse_restriction(): void
    {
        $o = $this->mkOrg();
        $a = $this->mkAdmin($o);
        $this->actingAs($a)->post('/admin/inventory/warehouses', ['name' => 'W1', 'code' => 'W1'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/inventory/warehouses', ['name' => 'W2', 'code' => 'W2'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/inventory/items', ['name' => 'Rice', 'code' => 'R', 'unit' => 'kg'])->assertSessionHasNoErrors();
        $w1 = DB::table('warehouses')->where('code', 'W1')->value('id');
        $w2 = DB::table('warehouses')->where('code', 'W2')->value('id');
        $item = DB::table('stock_items')->value('id');

        $this->actingAs($a)->post('/admin/inventory/receive', ['warehouse_id' => $w1, 'stock_item_id' => $item, 'quantity' => 8, 'batch_no' => 'B1', 'expires_on' => now()->addDays(50)->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/inventory/issue', ['warehouse_id' => $w1, 'stock_item_id' => $item, 'quantity' => 100, 'reason' => 'x'])->assertSessionHasErrors('quantity');
        $this->actingAs($a)->post('/admin/inventory/issue', ['warehouse_id' => $w1, 'stock_item_id' => $item, 'quantity' => 3, 'reason' => 'x'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post('/admin/inventory/transfer', ['warehouse_id' => $w1, 'to_warehouse_id' => $w2, 'stock_item_id' => $item, 'quantity' => 2])->assertSessionHasNoErrors();
        $batch = DB::table('stock_batches')->where('warehouse_id', $w1)->value('id');
        $this->actingAs($a)->post('/admin/inventory/adjust', ['batch_id' => $batch, 'delta' => -1, 'reason' => 'count'])->assertSessionHasNoErrors();
        $this->assertSame('3.00', $this->readQty($batch)); // unchanged until approved
        $req = DB::table('approval_requests')->value('id');
        $this->actingAs($a)->post("/admin/approvals/{$req}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('2.00', $this->readQty($batch));

        // an employee tied to W2 cannot touch W1
        $keeper = $this->mkUser($o, ['inventory.view', 'inventory.manage']);
        DB::table('warehouse_users')->insert(['warehouse_id' => $w2, 'user_id' => $keeper->id]);
        $this->actingAs($keeper)->post('/admin/inventory/receive', ['warehouse_id' => $w1, 'stock_item_id' => $item, 'quantity' => 1])->assertForbidden();
        $this->actingAs($keeper)->post('/admin/inventory/receive', ['warehouse_id' => $w2, 'stock_item_id' => $item, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->actingAs($keeper)->get('/admin/inventory')->assertOk()->assertDontSee('>W1<', false);
    }

    public function test_dashboard_preferences_are_saved(): void
    {
        $o = $this->mkOrg();
        $a = $this->mkAdmin($o);
        $this->actingAs($a)->post('/admin/dashboard/widgets', ['visible' => ['campaigns']])->assertRedirect();
        $hidden = json_decode(DB::table('user_preferences')->where('user_id', $a->id)->value('value'), true);
        $this->assertContains('beneficiaries', $hidden);
        $this->assertNotContains('campaigns', $hidden);
        $this->actingAs($a)->get('/admin')->assertOk();
    }
}
