<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Imports\Services\ExportData;
use App\Modules\Reports\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends AdminController
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $r)
    {
        $org = $this->orgId($r);

        return view('admin.dashboard', ['widgets' => $this->reports->dashboard($org, $r->user()), 'hidden' => $this->reports->hiddenWidgets($r->user())]);
    }

    public function widgets(Request $r)
    {
        $org = $this->orgId($r);
        $all = array_keys($this->reports->dashboard($org, $r->user()));
        $visible = (array) $r->input('visible', []);
        $this->reports->setHiddenWidgets($r->user(), array_values(array_diff($all, $visible)));

        return back()->with('ok', 'تم حفظ تفضيلات لوحة التحكم.');
    }

    public function reportsIndex(Request $r)
    {
        $org = $this->orgId($r);
        $acc = app(AccessService::class);
        $list = collect(ReportService::REPORTS)->filter(fn ($m) => $acc->can($r->user(), $org, $m['perm']));
        abort_if($list->isEmpty(), 403);

        return view('admin.reports.index', ['list' => $list]);
    }

    public function report(Request $r, string $key)
    {
        abort_unless(isset(ReportService::REPORTS[$key]), 404);
        $org = $this->allow($r, ReportService::REPORTS[$key]['perm']);
        $r->validate(['campaign_id'=>'nullable|uuid','area_id'=>'nullable|uuid','from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', \Illuminate\Validation\Rule::when($r->filled('from'), 'after_or_equal:from')]]);
        $filters = $r->only(['campaign_id', 'area_id', 'national_id', 'from', 'to', 'action']);
        $run = $filters;
        if (in_array($key, ['stock', 'movements'], true)) {
            // Warehouse limits come from the server, never from the request.
            $run['_warehouses'] = app(\App\Modules\Inventory\Services\InventoryService::class)->accessibleWarehouseIds($org, $r->user());
        }
        $csv = $r->query('format') === 'csv';
        $rep = $this->reports->run($key, $org, $run, export: $csv);

        if ($csv) {
            return app(ExportData::class)->sendPrepared('report', ['report_key' => $key] + $filters, 'report-'.$key, $rep['columns'], $rep['rows']);
        }

        return view('admin.reports.show', ['canDoc' => app(AccessService::class)->can($r->user(), $org, 'documents.manage'), 'key' => $key, 'rep' => $rep, 'filters' => $filters,
            'centerAreas' => $key === 'centers' ? \App\Modules\Geo\Models\Area::where('organization_id',$org)
                ->whereIn('id',DB::table('centers')->where('organization_id',$org)->whereNull('deleted_at')->select('area_id'))->orderBy('name')->get()->mapWithKeys(fn ($area)=>[$area->id=>$area->displayName()])->all() : [],
            'campaigns' => DB::table('campaigns')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('name')->get()]);
    }

    public function notifications(Request $r)
    {
        $org = $this->orgId($r);

        return view('admin.notifications', ['rows' => DB::table('ohon_notifications')->where('user_id', $r->user()->id)->where('organization_id', $org)->orderByDesc('created_at')->limit(100)->get()]);
    }

    public function readAll(Request $r)
    {
        $org = $this->orgId($r);
        DB::table('ohon_notifications')->where('user_id', $r->user()->id)->where('organization_id', $org)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('ok', 'تم تعليم الكل كمقروء.');
    }
}
