<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Core\Models\Center;
use App\Modules\Core\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ShellTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private Center $ca;
    private Center $cb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'منظمة الشل', 'slug' => 'shell']);
        $this->ca = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز ألف', 'code' => 'SA']);
        $this->cb = Center::create(['organization_id' => $this->org->id, 'name' => 'مركز باء', 'code' => 'SB']);
    }

    private function member(string $template, ?Center $center = null, ?User $u = null): User
    {
        $u ??= User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $this->org->id, 'center_id' => $center?->id, 'role_id' => RoleTemplates::ensure($this->org->id, $template)->id]);

        return $u;
    }

    public function test_admin_sees_sidebar_org_name_theme_toggle_and_user_menu(): void
    {
        $a = $this->member('admin');
        $this->actingAs($a)->get('/admin')->assertOk()
            ->assertSee('id="sidebar"', false)->assertSee('منظمة الشل')->assertSee('data-theme-toggle', false)
            ->assertSee('المستفيدون')->assertSee('تسجيل الخروج')->assertSee($a->name);
    }

    public function test_sidebar_hides_links_the_user_cannot_use(): void
    {
        $k = $this->member('inventory_keeper');
        $this->actingAs($k)->get('/admin')->assertOk()->assertSee('سجل الحركات')->assertDontSee('النسخ الاحتياطي')->assertDontSee('طلبات البوابة');
    }

    public function test_employee_listing_filters_before_pagination_and_preserves_organization_scope(): void
    {
        $admin = $this->member('admin');
        foreach (range(1, 26) as $number) {
            $this->member('data_entry', u: User::factory()->create(['name' => sprintf('Sample Employee %02d', $number)]));
        }
        $foreign = Organization::create(['name' => 'Other office', 'slug' => 'redesign-other-office']);
        $outsider = User::factory()->create(['name' => 'Sample Employee Outside']);
        Membership::create(['user_id' => $outsider->id, 'organization_id' => $foreign->id, 'role_id' => RoleTemplates::ensure($foreign->id, 'admin')->id]);

        $this->actingAs($admin)->get('/admin/users?q=sample+employee')->assertOk()
            ->assertSee('Sample Employee 01')->assertDontSee('Sample Employee 26')->assertDontSee('Sample Employee Outside');
        $this->get('/admin/users?q=sample+employee&page=2')->assertOk()
            ->assertSee('Sample Employee 26')->assertDontSee('Sample Employee Outside');
        $this->get('/admin/users?q=sample+employee+%25')->assertOk()->assertDontSee('Sample Employee 01');
    }

    public function test_inventory_filter_does_not_allow_access_to_unassigned_warehouses(): void
    {
        $keeper = $this->member('inventory_keeper');
        $admin = $this->member('admin');
        $inventory = app(\App\Modules\Inventory\Services\InventoryService::class);
        $assigned = $inventory->createWarehouse($this->org->id, 'Assigned storeroom', 'SHELL-W1');
        $restricted = $inventory->createWarehouse($this->org->id, 'Restricted storeroom', 'SHELL-W2');
        $item = $inventory->createItem($this->org->id, 'WASH', 'SHELL-ITEM');
        $inventory->receive($this->org->id, $assigned, $item, 3, 'DEMO-ASSIGNED', null, $admin);
        $inventory->receive($this->org->id, $restricted, $item, 2, 'DEMO-RESTRICTED', null, $admin);
        \Illuminate\Support\Facades\DB::table('warehouse_users')->insert(['warehouse_id' => $assigned, 'user_id' => $keeper->id]);

        $this->actingAs($keeper)->get('/admin/inventory?q=demo&sort=quantity')->assertOk()
            ->assertSee('DEMO-ASSIGNED')->assertDontSee('DEMO-RESTRICTED');
        $this->get('/admin/inventory?warehouse='.$restricted)->assertOk()->assertDontSee('DEMO-RESTRICTED');
    }

    public function test_center_manager_gets_center_navigation_and_selector_with_two_centers(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $this->actingAs($u)->get('/center')->assertOk()->assertSee('إعدادات المركز')->assertSee('مركز ألف')->assertDontSee('النسخ الاحتياطي')->assertDontSee('name="membership_id"', false);

        $this->member('center_manager', $this->cb, $u);
        $this->actingAs($u)->get('/center')->assertOk()->assertSee('name="membership_id"', false)->assertSee('مركز باء');
    }

    public function test_breadcrumbs_show_on_inner_pages(): void
    {
        $a = $this->member('admin');
        $this->actingAs($a)->get('/admin/beneficiaries')->assertOk()->assertSee('مسار الصفحة');
    }

    public function test_flash_message_renders_as_toast(): void
    {
        $u = $this->member('center_manager', $this->ca);
        $this->actingAs($u)->from('/center/settings')->followingRedirects()->put('/center/settings', ['phone' => '2'])->assertSee('data-toast', false)->assertSee('تم حفظ إعدادات المركز.');
    }

    public function test_login_page_has_no_sidebar_but_has_theme_toggle(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('id="sidebar"', false)->assertSee('data-theme-toggle', false);
    }

    public function test_components_render(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $html = Blade::render('<x-button variant="danger">حذف</x-button><x-button href="/x" variant="light">رابط</x-button><x-badge tone="green">فعّال</x-badge><x-alert type="error" title="خطأ">نص</x-alert><x-empty>لا شيء</x-empty><x-select name="s" label="اختر" :options="[\'a\' => \'أ\', \'b\' => \'ب\']" value="b" /><x-modal id="m1" title="نافذة">محتوى</x-modal><x-confirm action="/z" message="متأكد؟" label="احذف" /><x-loading />');
        $this->assertStringContainsString('btn-danger', $html);
        $this->assertStringContainsString('href="/x"', $html);
        $this->assertStringContainsString('<option value="b" selected>', preg_replace('/\s+/', ' ', $html) ?: '');
        $this->assertStringContainsString('<dialog id="m1"', $html);
        $this->assertStringContainsString('data-confirm="متأكد؟"', $html);
    }

    public function test_org_admin_can_view_a_center_of_own_org_but_not_another_orgs(): void
    {
        $a = $this->member('admin');
        $this->actingAs($a)->get('/admin/centers/' . $this->ca->id)->assertOk()->assertSee('مركز ألف')->assertSee('للقراءة فقط');

        $o2 = Organization::create(['name' => 'ثانية', 'slug' => 'shell2']);
        $foreign = Center::create(['organization_id' => $o2->id, 'name' => 'غريب', 'code' => 'FX']);
        $this->actingAs($a)->get('/admin/centers/' . $foreign->id)->assertNotFound();

        $keeper = $this->member('inventory_keeper');
        $this->actingAs($keeper)->get('/admin/centers/' . $this->ca->id)->assertForbidden();
    }
}
