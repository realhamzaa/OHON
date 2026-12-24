<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Approvals\Services\OperationPolicies;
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
        $filters = $r->validate(['warehouse' => 'nullable|uuid', 'q' => 'nullable|string|max:120', 'sort' => 'nullable|in:item,quantity,expiry']);
        $term = trim($filters['q'] ?? '');
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        return view('admin.inventory.index', [
            'warehouses' => DB::table('warehouses')->where('organization_id', $org)->whereIn('id', $wids)->orderBy('name')->get(),
            'items' => DB::table('stock_items')->where('organization_id', $org)->orderBy('name')->get(),
            'batches' => DB::table('stock_batches')->join('stock_items', 'stock_items.id', '=', 'stock_batches.stock_item_id')->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
                ->where('stock_batches.organization_id', $org)->whereIn('stock_batches.warehouse_id', $wids)->where(fn ($q) => $q->where('stock_batches.quantity', '>', 0)->orWhere('stock_batches.status', 'ok'))
                ->when(isset($filters['warehouse']), fn ($query) => $query->where('stock_batches.warehouse_id', $filters['warehouse']))
                ->when($term !== '', fn ($query) => $query->where(fn ($match) => $match
                    ->whereRaw("lower(stock_items.name) like ? escape '!'", [$like])
                    ->orWhereRaw("lower(stock_batches.batch_no) like ? escape '!'", [$like])))
                ->when(($filters['sort'] ?? '') === 'quantity', fn ($query) => $query->orderByDesc('stock_batches.quantity'))
                ->when(($filters['sort'] ?? '') === 'expiry', fn ($query) => $query->orderByRaw('stock_batches.expires_on is null')->orderBy('stock_batches.expires_on'))
                ->orderBy('warehouses.name')->orderBy('stock_items.name')->orderBy('stock_batches.expires_on')->orderBy('stock_batches.id')
                ->simplePaginate(30, ['stock_batches.*', 'stock_items.name as item_name', 'stock_items.unit', 'warehouses.name as warehouse_name'], 'batches')->withQueryString(),
            'reservations' => DB::table('stock_reservations')->join('campaigns', 'campaigns.id', '=', 'stock_reservations.campaign_id')->join('stock_items', 'stock_items.id', '=', 'stock_reservations.stock_item_id')
                ->join('warehouses', 'warehouses.id', '=', 'stock_reservations.warehouse_id')->where('stock_reservations.organization_id', $org)->whereIn('stock_reservations.warehouse_id', $wids)->where('stock_reservations.status', 'active')
                ->orderByDesc('stock_reservations.created_at')->orderBy('stock_reservations.id')
                ->simplePaginate(20, ['stock_reservations.*', 'campaigns.name as campaign_name', 'stock_items.name as item_name', 'warehouses.name as warehouse_name'], 'reservations')->withQueryString(),
            'campaigns' => DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->whereIn('status', ['draft', 'preparing', 'approved', 'active'])->orderBy('name')->get(),
            'aidTypes' => \App\Modules\Campaigns\Models\AidType::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(),
            'centers' => DB::table('centers')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('name')->get(),
            'low' => $this->inv->lowStock($org),
            'expiring' => $this->inv->expiring($org),
            'canManage' => app(\App\Modules\Access\Services\AccessService::class)->can($r->user(), $org, 'inventory.manage'),
        ]);
    }

    public function movements(Request $r)
    {
        $org = $this->allow($r, 'inventory.view');
        $r->validate(['from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable','date_format:Y-m-d', \Illuminate\Validation\Rule::when($r->filled('from'), 'after_or_equal:from')]]);
        $rep = app(\App\Modules\Reports\Services\ReportService::class)->run('movements', $org, $r->only(['from', 'to']) + ['_warehouses' => $this->inv->accessibleWarehouseIds($org, $r->user())]);

        return view('admin.reports.show', ['key' => 'movements', 'rep' => $rep, 'filters' => $r->only(['from', 'to'])]);
    }

    public function storeWarehouse(Request $r)
    {
        $org = $this->allow($r, 'inventory.all_warehouses'); // creating warehouses is organization-wide
        $d = $this->validateAr($r, ['name' => 'required|string|max:150', 'code' => 'nullable|string|max:50', 'center_id' => 'nullable|uuid'], ['name' => 'الاسم', 'code' => 'الرمز']);
        $this->inv->createWarehouse($org, $d['name'], $d['code'] ?? null, $d['center_id'] ?? null);

        return back()->with('ok', 'تمت إضافة المستودع.');
    }

    public function storeItem(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d=$r->validate(['name'=>'required|string|max:150','code'=>'nullable|string|max:50','unit'=>'nullable|string|max:30',
            'low_stock_threshold'=>'nullable|numeric|min:0','aid_type_id'=>'nullable|uuid']+$this->catalogRules());
        $catalog=\Illuminate\Support\Arr::only($d,array_keys($this->catalogRules()));
        $result=app(OperationPolicies::class)->execute($org,'stock_record',$d+['catalog'=>$catalog],$r->user());

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ الصنف.');
    }

    public function updateItem(Request $request,string $item)
    {
        $org=$this->allow($request,'inventory.manage');
        abort_unless(DB::table('stock_items')->where('organization_id',$org)->where('id',$item)->exists(),404);
        $data=$request->validate(['name'=>'required|string|max:150','unit'=>'required|string|max:30']+$this->catalogRules());
        $result=app(OperationPolicies::class)->execute($org,'stock_record',['item_id'=>$item,'catalog'=>$data],$request->user());

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ الصنف.');
    }

    private function catalogRules(): array
    {
        return ['name_en'=>'nullable|string|max:150','category'=>'nullable|string|max:120',
            'description'=>'nullable|string|max:3000','specifications'=>'nullable|string|max:3000'];
    }

    public function assignUser(Request $r)
    {
        $org = $this->allow($r, 'inventory.all_warehouses'); // a keeper must not widen his own access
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

    public function receiptBatches(Request $request)
    {
        $org = $this->allow($request, 'inventory.manage');
        $filters = $request->validate(['warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid',
            'q' => 'nullable|string|max:60', 'selected' => 'nullable|uuid']);
        $this->inv->assertWarehouseAccess($org, $request->user(), $filters['warehouse_id']);
        $base = DB::table('stock_batches')->where('organization_id', $org)->where('warehouse_id', $filters['warehouse_id'])
            ->where('stock_item_id', $filters['stock_item_id'])->where('status', 'ok')
            ->select('id', 'batch_no', 'supplier_lot', 'expires_on');
        $term = $filters['q'] ?? '';
        $rows = (clone $base)->when($term !== '', fn ($query) => $query->where(fn ($match) => $match
            ->where('batch_no', $this->ilike(), "%{$term}%")->orWhere('supplier_lot', $this->ilike(), "%{$term}%")))
            ->orderByDesc('created_at')->orderBy('id')->limit(40)->get();
        if (isset($filters['selected'])) {
            $selected = $base->where('id', $filters['selected'])->first();
            if ($selected) {
                $rows->prepend($selected);
            }
        }

        return response()->json($rows->unique('id')->values());
    }

    public function receive(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric', 'batch_no' => 'nullable|string|max:60', 'batch_id' => 'nullable|uuid', 'supplier_lot' => 'nullable|string|max:60', 'expires_on' => ['nullable', 'date_format:Y-m-d', \Illuminate\Validation\Rule::when($r->filled('produced_on'), 'after_or_equal:produced_on')], 'produced_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.($r->input('received_on') ?: \App\Support\OperationalDate::today())], 'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.\App\Support\OperationalDate::today()]],
            ['quantity' => 'الكمية', 'expires_on' => 'تاريخ الانتهاء']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $batch = isset($d['batch_id']) ? DB::table('stock_batches')->where('id', $d['batch_id'])
            ->where('organization_id', $org)->where('warehouse_id', $d['warehouse_id'])->where('stock_item_id', $d['stock_item_id'])
            ->first() : null;
        if (isset($d['batch_id']) && !$batch) {
            throw \Illuminate\Validation\ValidationException::withMessages(['batch_id' => __('الدفعة لا تطابق المستودع والصنف المختارين.')]);
        }
        $d['batch_no']=$batch?->batch_no ?? $d['batch_no'] ?? null;
        $d['expires_on']=$d['expires_on'] ?? $batch?->expires_on;
        $d['reason']=$r->validate(['reason'=>'nullable|string|max:300'])['reason'] ?? null;
        $result=app(OperationPolicies::class)->execute($org,'stock_receive',$d,$r->user(),$this->warehouseCenter($org,$d['warehouse_id']));

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم استلام المخزون.');
    }

    private function warehouseCenter(string $org,string $id): ?string
    {
        return DB::table('warehouses')->where('organization_id',$org)->where('id',$id)->value('center_id');
    }

    public function issue(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric', 'reason' => 'required|string|max:300'], ['quantity' => 'الكمية', 'reason' => 'السبب']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $result=app(OperationPolicies::class)->execute($org,'stock_move',$d+['movement'=>'issue'],$r->user(),$this->warehouseCenter($org,$d['warehouse_id']));

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم صرف المخزون.');
    }

    public function transfer(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['warehouse_id' => 'required|uuid', 'to_warehouse_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'quantity' => 'required|numeric'], ['quantity' => 'الكمية']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['to_warehouse_id']);
        $source=$this->warehouseCenter($org,$d['warehouse_id']);
        $target=$this->warehouseCenter($org,$d['to_warehouse_id']);
        $result=app(OperationPolicies::class)->execute($org,'stock_move',$d+['movement'=>'transfer'],$r->user(),$source===$target ? $source : null);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم النقل بين المستودعات.');
    }

    public function adjust(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['batch_id' => 'required|uuid', 'delta' => 'required|numeric', 'reason' => 'required|string|max:300'], ['delta' => 'مقدار التعديل', 'reason' => 'السبب']);
        $this->inv->assertBatchAccess($org, $r->user(), $d['batch_id']);
        $policy=app(OperationPolicies::class);
        if ($policy->steps($org,'stock_adjustment')!==null) {
            $warehouse=DB::table('stock_batches')->where('organization_id',$org)->where('id',$d['batch_id'])->value('warehouse_id');
            $result=$policy->execute($org,'stock_adjustment',$d,$r->user(),$this->warehouseCenter($org,$warehouse),$d['reason']);
            return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ تعديل المخزون.');
        }
        $this->inv->requestAdjustment($org, $d['batch_id'], (float) $d['delta'], $d['reason'], $r->user());

        return back()->with('ok', 'أُرسل طلب التعديل للموافقة. لن يتغير المخزون قبل الموافقة.');
    }

    public function writeOff(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['batch_id' => 'required|uuid', 'kind' => 'required|in:damaged,expired', 'reason' => 'required|string|max:300'], ['reason' => 'السبب']);
        $this->inv->assertBatchAccess($org, $r->user(), $d['batch_id']);
        $warehouse=DB::table('stock_batches')->where('organization_id',$org)->where('id',$d['batch_id'])->value('warehouse_id');
        $result=app(OperationPolicies::class)->execute($org,'stock_move',$d+['movement'=>'writeoff'],$r->user(),$this->warehouseCenter($org,$warehouse));

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم إخراج الدفعة من المخزون.');
    }

    public function reserve(Request $r)
    {
        $org = $this->allow($r, 'inventory.manage');
        $d = $this->validateAr($r, ['campaign_id' => 'required|uuid', 'stock_item_id' => 'required|uuid', 'warehouse_id' => 'required|uuid', 'quantity' => 'required|numeric'], ['quantity' => 'الكمية']);
        $this->inv->assertWarehouseAccess($org, $r->user(), $d['warehouse_id']);
        $result=app(OperationPolicies::class)->execute($org,'stock_reserve',$d,$r->user(),$this->warehouseCenter($org,$d['warehouse_id']));

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حجز الكمية للحملة.');
    }

    public function release(Request $r, string $reservation)
    {
        $org = $this->allow($r, 'inventory.manage');
        $this->inv->assertReservationAccess($org, $r->user(), $reservation);
        $warehouse=DB::table('stock_reservations')->where('organization_id',$org)->where('id',$reservation)->value('warehouse_id');
        $result=app(OperationPolicies::class)->execute($org,'stock_reserve',['reservation_id'=>$reservation],$r->user(),$this->warehouseCenter($org,$warehouse));

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم فك الحجز.');
    }
}
