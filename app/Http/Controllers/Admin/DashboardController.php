<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\AccessService;
use App\Modules\Imports\Services\Csv;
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
        $filters = $r->only(['campaign_id', 'national_id', 'from', 'to', 'action']);
        $rep = $this->reports->run($key, $org, $filters);

        if ($r->query('format') === 'csv') {
            return response(Csv::build($rep['columns'], $rep['rows']), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="report-' . $key . '.csv"']);
        }

        return view('admin.reports.show', ['canDoc' => app(AccessService::class)->can($r->user(), $org, 'documents.manage'), 'key' => $key, 'rep' => $rep, 'filters' => $filters,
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
