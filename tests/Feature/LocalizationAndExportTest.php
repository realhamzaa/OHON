<?php

namespace Tests\Feature;

use App\Jobs\BuildExport;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocalizationAndExportTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): array
    {
        $organization = Organization::create(['name' => 'Demo organization', 'slug' => Str::random(12)]);
        $user = User::factory()->create();
        Membership::create([
            'user_id' => $user->id, 'organization_id' => $organization->id,
            'role_id' => RoleTemplates::ensure($organization->id, 'admin')->id,
        ]);

        return [$organization, $user];
    }

    public function test_english_is_ltr_and_session_can_return_to_arabic(): void
    {
        $this->get('/login?lang=en')->assertOk()->assertHeader('Content-Language', 'en')
            ->assertSee('<html lang="en" dir="ltr">', false)->assertSee('Sign in')->assertSee('Password');
        [, $user] = $this->organization();
        $this->actingAs($user)->get('/admin/households/register')->assertRedirect('/admin/beneficiaries');
        $this->get('/admin/imports')->assertOk()->assertSee('Import and export')->assertSee('Queue beneficiary export');
        $this->get('/admin/reports/stock')->assertOk()->assertSee('Current stock');
        $this->get('/missing-page')->assertNotFound()->assertSee('Page not found');
        foreach (['/admin', '/admin/beneficiaries', '/admin/beneficiaries/create', '/admin/households', '/admin/geo',
            '/admin/campaigns', '/admin/inventory', '/admin/approvals', '/admin/users', '/admin/lists', '/admin/exports',
            '/admin/notifications', '/admin/reports', '/admin/documents', '/admin/backups', '/admin/portal-requests', '/pos'] as $page) {
            $this->get($page)->assertOk()->assertSee('<html lang="en" dir="ltr">', false);
        }
        $this->postJson('/admin/households/register', [])->assertUnprocessable()->assertSee('required');
        $this->get('/admin/households?lang=ar')->assertOk()->assertHeader('Content-Language', 'ar')
            ->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('سجلّ الأسر');
    }

    public function test_large_direct_export_prompts_to_queue_and_private_export_is_scoped_to_owner(): void
    {
        Storage::fake('local');
        Queue::fake();
        [$organization, $user] = $this->organization();
        [, $other] = $this->organization();
        foreach (array_chunk(range(1, 2001), 100) as $chunk) {
            DB::table('beneficiaries')->insert(array_map(fn ($number) => [
                'id' => (string) Str::uuid(), 'organization_id' => $organization->id,
                'beneficiary_number' => sprintf('B-%06d', $number), 'national_id' => 'DEMO-'.$number,
                'full_name' => 'Fixture '.$number,
            ], $chunk));
        }
        $this->actingAs($user)->get('/admin/export/beneficiaries?lang=en')->assertOk()
            ->assertSee('This file is large. Submit a request to prepare it in the background.');
        $this->post('/admin/exports/beneficiaries', ['format' => 'csv'])->assertRedirect(route('admin.exports.index'));
        $export = DB::table('export_requests')->sole();
        $this->assertSame('pending', $export->status);
        Queue::assertPushedOn('exports', BuildExport::class);
        $this->get('/admin/exports/'.$export->id.'/download')->assertNotFound();

        app()->call([(new BuildExport($export->id)), 'handle']);
        app()->call([(new BuildExport($export->id)), 'handle']);
        $ready = DB::table('export_requests')->sole();
        $this->assertSame('ready', $ready->status);
        $this->assertSame(2002, substr_count(Storage::disk('local')->get($ready->path), "\n"));
        $this->assertCount(1, Storage::disk('local')->allFiles('exports'));
        $this->get('/admin/exports/'.$ready->id.'/download')->assertDownload('beneficiaries.csv');
        $this->actingAs($other)->get('/admin/exports/'.$ready->id.'/download')->assertForbidden();
        DB::table('memberships')->where('user_id', $user->id)->update(['is_active' => false]);
        $this->actingAs($user)->get('/admin/exports/'.$ready->id.'/download')->assertForbidden();
    }
    public function test_report_and_center_jobs_use_the_request_permissions(): void
    {
        Storage::fake('local');
        Queue::fake();
        [$organization, $admin] = $this->organization();
        $center = \App\Modules\Core\Models\Center::create(['organization_id' => $organization->id, 'name' => 'Test center', 'code' => 'C1']);
        $manager = User::factory()->create();
        Membership::create(['organization_id' => $organization->id, 'user_id' => $manager->id, 'center_id' => $center->id,
            'role_id' => RoleTemplates::ensure($organization->id, 'center_manager')->id]);

        $this->actingAs($admin)->post('/admin/exports/reports/audit')->assertRedirect(route('admin.exports.index'));
        $report = DB::table('export_requests')->where('scope', 'report')->sole();
        app()->call([(new BuildExport($report->id)), 'handle']);
        $this->get('/admin/exports/'.$report->id.'/download')->assertDownload('report-audit.csv');

        $this->actingAs($manager)->post('/center/exports/receipts', ['center_id' => (string) Str::uuid()])
            ->assertRedirect(route('center.exports.index'));
        $export = DB::table('export_requests')->where('scope', 'center-receipts')->sole();
        $this->assertSame($center->id, json_decode($export->filters, true)['center_id']);
        app()->call([(new BuildExport($export->id)), 'handle']);
        $this->get('/center/exports/'.$export->id.'/download')->assertDownload('center-receipts.csv');
        $this->get('/center/exports/'.$report->id.'/download')->assertNotFound();
    }
}
