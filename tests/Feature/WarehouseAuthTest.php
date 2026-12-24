<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Core\Models\Organization;
use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WarehouseAuthTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private string $w1;
    private string $w2;
    private string $item;
    private string $batch1;
    private string $batch2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'wh', 'slug' => 'wh']);
        $this->admin = $this->who('admin');
        $inv = app(InventoryService::class);
        $this->w1 = $inv->createWarehouse($this->org->id, 'مستودع ١', 'W1');
        $this->w2 = $inv->createWarehouse($this->org->id, 'مستودع ٢', 'W2');
        $this->item = $inv->createItem($this->org->id, 'طحين', 'FL', 'kg');
        $this->batch1 = $inv->receive($this->org->id, $this->w1, $this->item, 10, 'B-ONE', null, $this->admin);
        $this->batch2 = $inv->receive($this->org->id, $this->w2, $this->item, 10, 'B-TWO', null, $this->admin);
    }

    private function who(string $template): User
    {
        $u = User::factory()->create();
        Membership::create(['user_id' => $u->id, 'organization_id' => $this->org->id, 'role_id' => RoleTemplates::ensure($this->org->id, $template)->id]);

        return $u;
    }

    private function keeper(): User
    {
        return $this->who('inventory_keeper');
    }

    private function assign(User $u, string $wh): void
    {
        DB::table('warehouse_users')->insert(['warehouse_id' => $wh, 'user_id' => $u->id]);
    }

    public function test_no_assignment_means_no_warehouse(): void
    {
        $this->assertSame([], app(InventoryService::class)->accessibleWarehouseIds($this->org->id, $this->keeper()));
    }

    public function test_assigned_keeper_cannot_adjust_write_off_transfer_or_release_in_other_warehouses(): void
    {
        $k = $this->keeper();
        $this->assign($k, $this->w1);
        $camp = Campaign::create(['organization_id' => $this->org->id, 'name' => 'ح', 'code' => 'K1', 'status' => 'active']);
        $res = app(InventoryService::class)->reserve($this->org->id, $camp->id, $this->item, $this->w2, 1, $this->admin);

        $this->actingAs($k)->post('/admin/inventory/adjust', ['batch_id' => $this->batch2, 'delta' => -1, 'reason' => 'x'])->assertForbidden();
        $this->actingAs($k)->post('/admin/inventory/write-off', ['batch_id' => $this->batch2, 'kind' => 'damaged', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($k)->post('/admin/inventory/transfer', ['warehouse_id' => $this->w2, 'to_warehouse_id' => $this->w1, 'stock_item_id' => $this->item, 'quantity' => 1])->assertForbidden();
        $this->actingAs($k)->post('/admin/inventory/transfer', ['warehouse_id' => $this->w1, 'to_warehouse_id' => $this->w2, 'stock_item_id' => $this->item, 'quantity' => 1])->assertForbidden();
        $this->actingAs($k)->post("/admin/inventory/reservations/{$res}/release")->assertForbidden();

        $this->assertEquals(10.0, (float) DB::table('stock_batches')->where('id', $this->batch2)->value('quantity'));
        $this->assertEquals(10.0, (float) DB::table('stock_batches')->where('id', $this->batch1)->value('quantity'));
        $this->assertSame('active', DB::table('stock_reservations')->where('id', $res)->value('status'));
    }

    public function test_assigned_keeper_sees_only_his_warehouse(): void
    {
        $k = $this->keeper();
        $this->assign($k, $this->w1);
        $this->actingAs($k)->get('/admin/inventory')->assertOk()->assertSee('B-ONE')->assertDontSee('B-TWO');
    }

    public function test_stock_and_movement_reports_are_limited_to_accessible_warehouses(): void
    {
        $k = $this->keeper();
        $this->assign($k, $this->w1);
        $this->actingAs($k)->get('/admin/reports/stock')->assertOk()->assertSee('B-ONE')->assertDontSee('B-TWO');
        $this->actingAs($k)->get('/admin/inventory/movements')->assertOk()->assertDontSee('B-TWO');
        $this->actingAs($this->admin)->get('/admin/reports/stock')->assertOk()->assertSee('B-ONE')->assertSee('B-TWO');
    }

    public function test_keeper_cannot_create_warehouses_or_assign_himself_more(): void
    {
        $k = $this->keeper();
        $this->assign($k, $this->w2);
        $this->actingAs($k)->post('/admin/inventory/warehouses', ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->actingAs($k)->post('/admin/inventory/warehouses/users', ['warehouse_id' => $this->w1, 'login' => $k->email])->assertForbidden();
        $this->assertSame(1, DB::table('warehouse_users')->where('user_id', $k->id)->count());
    }

    public function test_admin_can_assign_a_keeper(): void
    {
        $k = $this->keeper();
        $this->actingAs($this->admin)->post('/admin/inventory/warehouses/users', ['warehouse_id' => $this->w1, 'login' => $k->email])->assertSessionHasNoErrors();
        $this->assertSame([$this->w1], app(InventoryService::class)->accessibleWarehouseIds($this->org->id, $k));
    }

    public function test_other_organizations_warehouses_are_never_accessible(): void
    {
        $o2 = Organization::create(['name' => 'o2', 'slug' => 'wh2']);
        $w = app(InventoryService::class)->createWarehouse($o2->id, 'غريب', 'ZZ');
        $this->assertNotContains($w, app(InventoryService::class)->accessibleWarehouseIds($this->org->id, $this->admin));
    }
}
