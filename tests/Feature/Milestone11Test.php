<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Backup\Services\BackupService;
use App\Modules\Beneficiaries\Models\Beneficiary;
use App\Modules\Beneficiaries\Services\BeneficiaryService;
use App\Modules\Core\Models\Organization;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Milestone11Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        BackupService::$dumper = null;
        BackupService::$restorer = null;
        parent::tearDown();
    }

    private function orgAdmin(string $slug = 'm11'): array
    {
        $o = Organization::create(['name' => $slug, 'slug' => $slug]);
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, 'admin')->id]);

        return [$o, $u];
    }

    // ---------- documents ----------

    public function test_document_numbers_are_unique_signed_and_never_reused(): void
    {
        [$o, $u] = $this->orgAdmin();
        $svc = new DocumentService();
        $d1 = $svc->issue($o->id, 'EVT', $svc->buildEvent('محضر', "سطر 1\nسطر 2"), ['source' => 'event'], $u);
        $d2 = $svc->issue($o->id, 'EVT', $svc->buildEvent('محضر 2', 'x'), ['source' => 'event'], $u);
        $year = now()->format('Y');
        $this->assertSame("OH-EVT-{$year}-000001", $d1->number);
        $this->assertSame("OH-EVT-{$year}-000002", $d2->number);

        $v = $svc->verify($d1->number);
        $this->assertTrue($v['hash_ok']);
        $this->assertTrue($v['signature_ok']);
        $this->assertSame('issued', $v['status']);

        $svc->cancel($o->id, $d1->id, 'خطأ في الإدخال', $u);
        $this->assertSame('cancelled', $svc->verify($d1->number)['status']);
        $d3 = $svc->issue($o->id, 'EVT', $svc->buildEvent('محضر 3', 'y'), ['source' => 'event'], $u);
        $this->assertSame("OH-EVT-{$year}-000003", $d3->number); // the cancelled number is not reused
    }

    public function test_tampering_with_the_stored_copy_is_detected(): void
    {
        [$o, $u] = $this->orgAdmin();
        $svc = new DocumentService();
        $d = $svc->issue($o->id, 'EVT', $svc->buildEvent('محضر', 'نص'), ['source' => 'event'], $u);
        Storage::disk('local')->put($d->content_path, '{"title":"changed"}');
        $v = $svc->verify($d->number);
        $this->assertFalse($v['hash_ok']);
        $this->assertFalse($v['signature_ok']);
        $this->get('/verify/' . $d->number)->assertOk()->assertSee('فشل فحص السلامة');
    }

    public function test_document_replace_and_http_flow(): void
    {
        [$o, $u] = $this->orgAdmin();
        $this->actingAs($u)->get('/admin/documents')->assertOk();
        $this->actingAs($u)->post('/admin/documents/event', ['title' => 'اجتماع', 'body' => 'تم الاتفاق'])->assertRedirect();
        $d = DB::table('documents')->first();
        $this->actingAs($u)->get("/admin/documents/{$d->id}")->assertOk()->assertSee($d->number);
        $this->actingAs($u)->get("/admin/documents/{$d->id}/download")->assertOk();

        $this->actingAs($u)->post("/admin/documents/{$d->id}/replace", ['body' => ''])->assertSessionHasErrors('body');
        $this->actingAs($u)->post("/admin/documents/{$d->id}/replace", ['body' => 'نص جديد'])->assertRedirect();
        $this->assertSame(2, DB::table('documents')->count());
        $this->assertSame('replaced', DB::table('documents')->where('id', $d->id)->value('status'));
        $this->actingAs($u)->post("/admin/documents/{$d->id}/cancel", ['reason' => 'x'])->assertSessionHasErrors('document');

        $this->actingAs($u)->post('/admin/documents/report', ['key' => 'campaigns'])->assertRedirect();
        $rep = DB::table('documents')->where('type', 'REP')->first();
        $this->assertNotNull($rep);
        $this->assertStringContainsString('REP', $rep->number);

        // public page shows no login requirement and the replaced status
        $this->get('/verify/' . $d->number)->assertOk()->assertSee('استُبدلت');
        $this->get('/verify/NOPE-1')->assertOk()->assertSee('لا توجد وثيقة');
        $file = UploadedFile::fake()->createWithContent('o.json', Storage::disk('local')->get($rep->content_path));
        $this->post('/verify/' . $rep->number, ['file' => $file])->assertOk()->assertSee('مطابق تماماً');

        $this->artisan('ohon:verify-documents')->assertSuccessful();
    }

    public function test_documents_need_permission_and_org_isolation(): void
    {
        [$o, $u] = $this->orgAdmin();
        [, $other] = $this->orgAdmin('other');
        $svc = new DocumentService();
        $d = $svc->issue($o->id, 'EVT', $svc->buildEvent('t', 'x'), ['source' => 'event'], $u);
        $this->actingAs($other)->get("/admin/documents/{$d->id}")->assertForbidden();

        $clerk = User::factory()->create();
        Membership::create(['user_id' => $clerk->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, 'distribution_clerk')->id]);
        $this->actingAs($clerk)->get('/admin/documents')->assertForbidden();
        $this->actingAs($clerk)->get('/admin/backups')->assertForbidden();
        $this->actingAs($clerk)->get('/admin/portal-requests')->assertForbidden();
    }

    // ---------- backup ----------

    public function test_backup_encrypts_verifies_and_detects_tampering(): void
    {
        [$o, $u] = $this->orgAdmin();
        BackupService::$dumper = fn (string $out) => file_put_contents($out, 'PGDMP-fake-content');
        $svc = new BackupService();
        $b = $svc->run('manual', $u);
        $this->assertSame('ok', $b->status);
        $blob = Storage::disk('local')->get('backups/' . $b->file_name);
        $this->assertStringNotContainsString('PGDMP-fake-content', $blob);
        $this->assertSame('PGDMP-fake-content', $svc->decrypt($blob));
        $this->assertTrue($svc->verify($b->id)['ok']);

        Storage::disk('local')->put('backups/' . $b->file_name, $blob . 'x');
        $this->assertFalse($svc->verify($b->id)['ok']);
        Storage::disk('local')->put('backups/' . $b->file_name, $blob);
        config(['ohon.backup.key' => 'a-different-key']);
        $this->assertFalse($svc->verify($b->id)['ok']); // wrong key cannot open it
    }

    public function test_backup_failure_is_logged_not_thrown(): void
    {
        BackupService::$dumper = function () { throw new \RuntimeException('pg_dump missing'); };
        $b = (new BackupService())->run('daily');
        $this->assertSame('failed', $b->status);
        $this->assertStringContainsString('pg_dump missing', $b->error);
    }

    public function test_retention_keeps_7_daily_4_weekly_3_monthly(): void
    {
        $items = [];
        $day = \Carbon\Carbon::parse('2026-12-03 02:00:00');
        for ($i = 0; $i < 120; $i++) {
            $items[] = ['id' => 'b' . $i, 'at' => $day->copy()->subDays($i)->toDateTimeString()];
        }
        $keep = BackupService::keepIds($items, 7, 4, 3);
        for ($i = 0; $i < 7; $i++) {
            $this->assertContains('b' . $i, $keep); // last 7 days all kept
        }
        $this->assertNotContains('b9', $keep);
        $this->assertLessThanOrEqual(7 + 4 + 3, count($keep));
        $this->assertGreaterThan(7, count($keep));
    }

    public function test_restore_needs_permission_password_and_confirmation(): void
    {
        [$o, $u] = $this->orgAdmin();
        BackupService::$dumper = fn (string $out) => file_put_contents($out, 'DUMP-1');
        $restored = [];
        BackupService::$restorer = function (string $file) use (&$restored) { $restored[] = file_get_contents($file); };
        $b = (new BackupService())->run('manual', $u);

        $this->actingAs($u)->get('/admin/backups')->assertOk()->assertSee('استعادة');
        $this->actingAs($u)->get("/admin/backups/{$b->id}/restore")->assertOk()->assertSee('تحذير');
        $this->actingAs($u)->get("/admin/backups/{$b->id}/download")->assertOk();

        $bad = ['ack' => 1, 'confirm' => 'استعادة', 'password' => 'wrong-password'];
        $this->actingAs($u)->post("/admin/backups/{$b->id}/restore", $bad)->assertSessionHasErrors('password');
        $this->actingAs($u)->post("/admin/backups/{$b->id}/restore", ['ack' => 1, 'confirm' => 'نعم', 'password' => 'password'])->assertSessionHasErrors('confirm');
        $this->actingAs($u)->post("/admin/backups/{$b->id}/restore", ['confirm' => 'استعادة', 'password' => 'password'])->assertSessionHasErrors('ack');
        $this->assertSame([], $restored);

        $this->actingAs($u)->post("/admin/backups/{$b->id}/restore", ['ack' => 1, 'confirm' => 'استعادة', 'password' => 'password'])->assertRedirect(route('login'));
        $this->assertSame(['DUMP-1'], $restored);
        $this->assertTrue(DB::table('backups')->where('kind', 'pre_restore')->where('status', 'ok')->exists()); // safety backup was taken first
    }

    public function test_restore_is_refused_for_a_tampered_backup(): void
    {
        [$o, $u] = $this->orgAdmin();
        BackupService::$dumper = fn (string $out) => file_put_contents($out, 'DUMP');
        $called = false;
        BackupService::$restorer = function () use (&$called) { $called = true; };
        $svc = new BackupService();
        $b = $svc->run('manual', $u);
        Storage::disk('local')->put('backups/' . $b->file_name, 'garbage');
        $this->actingAs($u)->post("/admin/backups/{$b->id}/restore", ['ack' => 1, 'confirm' => 'استعادة', 'password' => 'password'])->assertSessionHasErrors('backup');
        $this->assertFalse($called);
    }

    public function test_backup_command_and_upload(): void
    {
        [$o, $u] = $this->orgAdmin();
        BackupService::$dumper = fn (string $out) => file_put_contents($out, 'DUMP');
        $this->artisan('ohon:backup --kind=manual')->assertSuccessful();
        $b = DB::table('backups')->first();
        $blob = Storage::disk('local')->get('backups/' . $b->file_name);
        $this->actingAs($u)->post('/admin/backups/upload', ['file' => UploadedFile::fake()->createWithContent('x.ohonbak', $blob)])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('backups')->count());
        $this->actingAs($u)->post('/admin/backups/upload', ['file' => UploadedFile::fake()->createWithContent('y.ohonbak', 'not a backup')])->assertSessionHasErrors('file');
    }

    // ---------- portal ----------

    private function portalOn(string $mode = 'online', string $slug = 'm11'): void
    {
        config(['ohon.portal.mode' => $mode, 'ohon.portal.org_slug' => $slug]);
    }

    public function test_portal_is_off_by_default_and_lan_mode_blocks_public_ips(): void
    {
        $this->orgAdmin();
        $this->get('/portal')->assertNotFound();
        $this->portalOn('lan');
        $this->get('/portal')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->get('/portal')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.20'])->get('/portal')->assertOk();
    }

    public function test_portal_request_needs_staff_approval_before_anything_changes(): void
    {
        [$o, $u] = $this->orgAdmin();
        $this->portalOn();
        $city = (new AreaService())->create($o->id, 'city', 'غزة', 'C1');
        $nbh = (new AreaService())->create($o->id, 'neighborhood', 'الرمال', 'N1', $city->id);
        foreach (['/portal', '/portal/request', '/portal/track', '/portal/me'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/portal/request', ['website' => 'spam', 'type' => 'register', 'national_id' => '700', 'full_name' => 'Bot', 'phone' => '0599000000'])->assertRedirect();
        $this->assertSame(0, DB::table('portal_requests')->count()); // honeypot

        $res = $this->post('/portal/request', ['type' => 'register', 'national_id' => '700', 'full_name' => 'سامي', 'phone' => '0599000111',
            'city_id' => $city->id, 'neighborhood_id' => $nbh->id, 'address_line' => 'قرب المسجد'])->assertOk()->assertSee('R-');
        $req = DB::table('portal_requests')->first();
        $this->assertSame('pending', $req->status);
        $this->assertSame(0, Beneficiary::count()); // nothing official yet
        $this->post('/portal/request', ['type' => 'register', 'national_id' => '700', 'full_name' => 'سامي', 'phone' => '0599000111'])->assertSessionHasErrors('national_id'); // already pending

        $this->post('/portal/track', ['code' => $req->tracking_code, 'national_id' => '700'])->assertOk()->assertSee('قيد المراجعة');
        $this->post('/portal/track', ['code' => $req->tracking_code, 'national_id' => '999'])->assertOk()->assertSee('لا يوجد طلب مطابق');

        $this->actingAs($u)->get('/admin/portal-requests')->assertOk()->assertSee('سامي');
        $this->actingAs($u)->get("/admin/portal-requests/{$req->id}")->assertOk();
        $this->actingAs($u)->post("/admin/portal-requests/{$req->id}/approve")->assertRedirect();
        $b = Beneficiary::where('national_id', '700')->firstOrFail();
        $this->assertSame('سامي', $b->full_name);
        $this->assertSame($nbh->id, $b->override_area_id);
        $this->assertSame('approved', DB::table('portal_requests')->where('id', $req->id)->value('status'));
        $this->actingAs($u)->post("/admin/portal-requests/{$req->id}/approve")->assertSessionHasErrors('request'); // decided once
        $this->assertTrue(DB::table('audit_logs')->where('action', 'portal.request_approved')->exists());
    }

    public function test_portal_update_reject_and_privacy_lookup(): void
    {
        [$o, $u] = $this->orgAdmin();
        $this->portalOn();
        (new BeneficiaryService())->create($o->id, ['full_name' => 'قديم', 'national_id' => '800', 'phone' => '0599123456','date_of_birth'=>'1980-01-02']);

        $this->post('/portal/me', ['national_id'=>'800','phone'=>'0599123456','birth'=>'1980-01-02'])->assertOk()->assertSee('قديم');
        $this->post('/portal/me', ['national_id'=>'800','phone'=>'0590000000','birth'=>'1980-01-02'])->assertOk()->assertDontSee('قديم')->assertSee('تعذّر التحقق');
        $this->post('/portal/me', ['national_id'=>'801','phone'=>'0599123456','birth'=>'1980-01-02'])->assertOk()->assertSee('تعذّر التحقق');

        $this->post('/portal/request', ['type' => 'update', 'national_id' => '800', 'full_name' => 'جديد', 'phone' => '0599123456'])->assertOk();
        $req = DB::table('portal_requests')->first();
        $this->actingAs($u)->post("/admin/portal-requests/{$req->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($u)->post("/admin/portal-requests/{$req->id}/reject", ['reason' => 'بيانات ناقصة'])->assertRedirect();
        $this->assertSame('قديم', Beneficiary::where('national_id', '800')->value('full_name'));
        $this->post('/portal/track', ['code' => $req->tracking_code, 'national_id' => '800'])->assertSee('بيانات ناقصة');

        $this->post('/portal/request', ['type' => 'update', 'national_id' => '800', 'full_name' => 'جديد', 'phone' => '0599123456'])->assertOk();
        $req2 = DB::table('portal_requests')->where('status', 'pending')->first();
        $this->actingAs($u)->post("/admin/portal-requests/{$req2->id}/approve")->assertSessionHasErrors('reason');
        $this->post("/admin/portal-requests/{$req2->id}/approve",['manual_review'=>1,'reason'=>'Verified in person'])->assertRedirect();
        $this->assertSame('جديد', Beneficiary::where('national_id', '800')->value('full_name'));
        $this->assertTrue(DB::table('beneficiary_histories')->exists()); // old value kept in history
    }

    // ---------- import address columns ----------

    public function test_import_accepts_optional_address_columns_for_new_beneficiaries(): void
    {
        [$o, $u] = $this->orgAdmin();
        $city = (new AreaService())->create($o->id, 'city', 'غزة', 'C1');
        (new AreaService())->create($o->id, 'neighborhood', 'الرمال', 'N1', $city->id);
        $csv = "national_id,full_name,city,neighborhood,landmark\n000000501,A,غزة,الرمال,قرب المسجد\n000000502,B,مدينة وهمية,,\n000000503,C,,,\n";
        $this->actingAs($u)->post('/admin/imports', ['type' => 'beneficiaries', 'file' => UploadedFile::fake()->createWithContent('b.csv', $csv)])->assertRedirect();
        $batch = DB::table('import_batches')->first();
        $this->assertSame('invalid', DB::table('import_rows')->where('national_id', '000000502')->value('status'));
        $this->actingAs($u)->post("/admin/imports/{$batch->id}/confirm")->assertRedirect();
        $a = Beneficiary::where('national_id', '000000501')->firstOrFail();
        $this->assertNotNull($a->override_area_id);
        $this->assertSame('قرب المسجد', $a->override_address_line);
        $this->assertNull(Beneficiary::where('national_id', '000000503')->value('override_area_id'));
        $this->assertNull(Beneficiary::where('national_id', '000000502')->first());
        $this->actingAs($u)->get('/admin/imports/template')->assertOk()->assertSee('landmark');
    }

    public function test_new_pages_render_for_admin(): void
    {
        [$o, $u] = $this->orgAdmin();
        foreach (['/admin/documents', '/admin/backups', '/admin/portal-requests', '/admin/reports/campaigns'] as $url) {
            $this->actingAs($u)->get($url)->assertOk();
        }
        $this->actingAs($u)->get('/admin/reports/campaigns')->assertSee('إصدار وثيقة رسمية');
    }
}
