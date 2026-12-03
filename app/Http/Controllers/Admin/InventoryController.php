<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Inventory\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryController extends AdminController
{
    public function __construct(private InventoryService $inv) {}

    public function index(Request $r)
    {
        $org = $this->allow($r, 'inventory.view');
        $wids = $this->inv->accessibleWarehouseIds($org, $r->user());

        return view('admin.inventory.index', [
            'warehouses' => DB::table('warehouses')->where('organization_id', $org)->whereIn('id', $wids)->orderBy('name')->get(),
            'items' => DB::table('stock_items')->where('organization_id', $org)->orderBy('name')->get(),
            'batches' => DB::table('stock_batches')->join('stock_items', 'stock_items.id', '=', 'stock_batches.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
                ->where('stock_batches.organization_id', $org)->whereIn('stock_batches.warehouse_id', $wids)->where(fn ($q) => $q->where('stock_batches.quantity', '>', 0)->orWhere('stock_batches.status', 'ok'))
                ->orderBy('warehouses.name')->orderBy('stock_items.name')->orderBy('stock_batches.expires_on')
                ->get(['stock_batches.*', 'stock_items.name as item_name', 'stock_items.unit', 'warehouses.name as warehouse_name']),
            'reservations' => DB::table('stock_reservations')->join('campaigns', 'campaigns.id', '=', 'stock_reservations.campaign_id')->join('stock_items', 'stock_items.id', '=', 'stock_reservations.stock_item_id')
                ->join('warehouses', 'warehouses.id', '=', 'stock_reservations.warehouse_id')->where('stock_reservations.organization_id', $org)->where('stock_reservations.status', 'active')
                ->get(['stock_reservations.*', 'campaigns.name as campaign_name', 'stock_items.name as item_name', 'warehouses.name as warehouse_name']),
            'campaigns' => DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->whereIn('status', ['draft', 'preparing', 'approved', 'active'])->orderBy('name')->get(),
            'aidTypes' => DB::table('aid_types')->where('organization_id', $org)->orderBy('name')->get(),
            'centers' => DB::table('centers')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('name')->get(),
            'low' => $this->inv->lowStock($org),
            'expiring' => $this->inv->expiring($org),
            'canManage' => app(\App\Modules\Access\Services\AccessService::class)->can($r->user(), $org, 'inventory.manage'),
        ]);
    }

    public function movements(Request $r)
    {
        $org = $this->allow($r, 'inventory.view');
        $rep = app(\App\Modules\Reports\Services\ReportService::class)->run('movements', $org, $r->only(['from', 'to']));

        return view('admin.reports.show', ['key' => 'movements', 'rep' => $rep, 'filters' => $r->only(['from', 'to'])]);
    }

    public function storeWarehouse(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['name' => 'required|string|max:150', 'code' => 'required|string|max:50', 'center_id' => 'nullable|uuid'], ['name' => 'الاسم', 'code' => 'الرمز']);
        $this->inv->createWarehouse($org, $d['name'], $d['code'], $d['center_id'] ?? null);

        return back()->with('ok', 'تمت إضافة المستودع.');
    }

    public function storeItem(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['name' => 'required|string|max:150', 'code' => 'required|string|max:50', 'unit' => 'nullable|string|max:30', 'low_stock_threshold' => 'nullable|numeric|min:0', 'aid_type_id' => 'nullable|uuid'],
            ['name' => 'الاسم', 'code' => 'الرمز', 'unit' => 'الوحدة']);
        $this->inv->createItem($org, $d['name'], $d['code'], $d['unit'] ?? 'unit', (float) ($d['low_stock_threshold'] ?? 0), $d['aid_type_id'] ?? null);

        return back()->with('ok', 'تمت إضافة الصنف.');
    }

    public function assignUser(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'login' => 'required|string|max:255'], ['login' => 'اسم المستخدم أو البريد']);
        abort_unless(DB::table('warehouses')->where('id', $d['warehouse_id'])->where('organization_id', $org)->exists(), 404);
        $u = DB::table('users')->join('memberships', 'memberships.user_id', '=', 'users.id')->where('memberships.organization_id', $org)
            ->where(fn ($q) => $q->where('users.email', $d['login'])->orWhere('users.username', strtolower($d['login'])))->select('users.id')->first();
        if (! $u) {
            return back()->withErrors(['login' => 'لا يوجد موظف بهذا الاسم أو البريد في المنظمة.']);
        }
        DB::table('warehouse_users')->updateOrInsert(['warehouse_id' => $d['warehouse_id'], 'user_id' => $u->id], []);

        return back()->with('ok', 'تم تقييد الموظف بهذا المستودع (يرى المستودعات المعيّنة له فقط).');
    }

    public function receive(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric', 'batch_no' => 'nullable|string|max:60', 'expires_on' => 'nullable|date'],
            ['quantity' => 'الكمية', 'expires_on' => 'تاريخ الانتهاء']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $this->inv->receive($org, $d['warehouse_id'], $d['stock_item_id'], (float) $d['quantity'], $d['batch_no'] ?? null, $d['expires_on'] ?? null, $r->user(), $r->input('reason'));

        return back()->with('ok', 'تم استلام المخزون.');
    }

    public function issue(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric', 'reason' => 'required|string|max:300'], ['quantity' => 'الكمية', 'reason' => 'السبب']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $taken = $this->inv->issue($org, $d['warehouse_id'], $d['stock_item_id'], (float) $d['quantity'], $r->user(), $d['reason']);

        return back()->with('ok', 'تم الصرف من ' . count($taken) . ' دفعة (الأقرب انتهاءً أولاً).');
    }

    public function transfer(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'to_warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric'], ['quantity' => 'الكمية']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $this->inv->transfer($org, $d['warehouse_id'], $d['to_warehouse_id'], $d['stock_item_id'], (float) $d['quantity'], $r->user(), $r->input('reason'));

        return back()->with('ok', 'تم النقل بين المستودعات.');
    }

    public function adjust(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['batch_id' => 'required|uuid', 'delta' => 'required|numeric', 'reason' => 'required|string|max:300'], ['delta' => 'مقدار التعديل', 'reason' => 'السبب']);
        $this->inv->requestAdjustment($org, $d['batch_id'], (float) $d['delta'], $d['reason'], $r->user());

        return back()->with('ok', 'أُرسل طلب التعديل للموافقة. لن يتغير المخزون قبل الموافقة.');
    }

    public function writeOff(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['batch_id' => 'required|uuid', 'kind' => 'required|in:damaged,expired', 'reason' => 'required|string|max:300'], ['reason' => 'السبب']);
        $this->inv->writeOff($org, $d['batch_id'], $d['kind'], $d['reason'], $r->user());

        return back()->with('ok', 'تم إخراج الدفعة من المخزون.');
    }

    public function reserve(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['campaign_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'warehouse_id' => 'required|uuid', 'quantity' => 'required|numeric'], ['quantity' => 'الكمية']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $this->inv->reserve($org, $d['campaign_id'], $d['stock_item_id'], $d['warehouse_id'], (float) $d['quantity'], $r->user());

        return back()->with('ok', 'تم حجز الكمية للحملة.');
    }

    public function release(Request $r, string $reservation)
    {
        $org = $this->allow($r, 'inventory.manage');
        $this->inv->release($org, $reservation, $r->user());

        return back()->with('ok', 'تم فك الحجز.');
    }
}
