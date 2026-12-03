<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
    }

    private function member(string $slug, string $template): array
    {
        $o = Organization::create(['name' => $slug, 'slug' => $slug]);
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $o->id, 'role_id' => RoleTemplates::ensure($o->id, $template)->id]);

        return [$o, $u];
    }

    /** @return array<int,string> every admin page that needs no route parameter */
    private function adminPages(): array
    {
        $urls = [];
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'admin') && ! str_contains($route->uri(), '{')) {
                $urls[] = '/' . ltrim($route->uri(), '/');
            }
        }

        return array_values(array_unique($urls));
    }

    public function test_guests_are_sent_to_login_from_every_admin_page(): void
    {
        $pages = $this->adminPages();
        $this->assertNotEmpty($pages);
        foreach ($pages as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_admin_pages_never_crash_for_an_admin(): void
    {
        [, $admin] = $this->member('adm', 'admin');
        foreach ($this->adminPages() as $url) {
            $status = $this->actingAs($admin)->get($url)->getStatusCode();
            $this->assertLessThan(500, $status, "{$url} returned {$status}");
        }
    }

    public function test_a_clerk_cannot_open_management_pages(): void
    {
        [, $clerk] = $this->member('clk', 'distribution_clerk');
        foreach (['/admin/users', '/admin/backups', '/admin/documents', '/admin/beneficiaries'] as $url) {
            $this->assertContains($this->actingAs($clerk)->get($url)->getStatusCode(), [302, 403], $url);
        }
    }

    public function test_security_headers_are_sent(): void
    {
        $r = $this->get('/login');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_signed_in_pages_are_not_cached(): void
    {
        [, $admin] = $this->member('nc', 'admin');
        $this->assertStringContainsString('no-store', (string) $this->actingAs($admin)->get('/admin')->headers->get('Cache-Control'));
    }

    public function test_audit_rows_cannot_be_changed_or_deleted(): void
    {
        $row = AuditLog::create(['action' => 'x.y', 'subject_type' => 'T']);
        try {
            $row->update(['action' => 'changed']);
            $this->fail('update must throw');
        } catch (\LogicException $e) {
            $this->assertSame('x.y', AuditLog::first()->action);
        }
        try {
            $row->delete();
            $this->fail('delete must throw');
        } catch (\LogicException $e) {
            $this->assertSame(1, AuditLog::count());
        }
    }

    public function test_arabic_error_pages(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()->assertSee('الصفحة غير موجودة');
        [, $clerk] = $this->member('err', 'distribution_clerk');
        $r = $this->actingAs($clerk)->get('/admin/users');
        if ($r->getStatusCode() === 403) {
            $r->assertSee('غير مسموح');
        }
    }

    public function test_dashboard_shows_arabic_campaign_status_not_raw_codes(): void
    {
        [$o, $admin] = $this->member('dash', 'admin');
        \App\Modules\Campaigns\Models\Campaign::create(['organization_id' => $o->id, 'name' => 'C', 'code' => 'C1', 'status' => 'draft']);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('مسودة');
    }

    public function test_one_organization_cannot_see_anothers_beneficiaries(): void
    {
        [$o1, $u1] = $this->member('iso1', 'admin');
        [$o2] = $this->member('iso2', 'admin');
        \App\Modules\Beneficiaries\Models\Beneficiary::create(['organization_id' => $o2->id, 'full_name' => 'سري جداً', 'national_id' => '555000111', 'beneficiary_number' => 'X-1', 'is_active' => true]);
        $this->actingAs($u1)->get('/admin/beneficiaries?q=555000111')->assertOk()->assertDontSee('سري جداً');
    }

    public function test_ohon_check_runs_and_fails_when_debug_is_on(): void
    {
        config(['app.debug' => true]);
        $this->artisan('ohon:check')->assertFailed();
        config(['app.debug' => false]); // never touch database.default: it would break the sqlite test connection
        $levels = collect((new \App\Console\Commands\OhonCheck())->results())->pluck(0)->all();
        $this->assertContains('ok', $levels);
    }
}
