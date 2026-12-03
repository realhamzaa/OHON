<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\PermissionCatalog;
use App\Modules\Approvals\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApprovalController extends AdminController
{
    public function __construct(private ApprovalService $svc) {}

    /** Anyone who can decide or who made requests sees the list; others get 403. */
    public function index(Request $r)
    {
        $org = $this->orgId($r);
        $can = app(\App\Modules\Access\Services\AccessService::class);
        $mine = DB::table('approval_requests')->where('organization_id', $org)->where('requested_by', $r->user()->id)->exists();
        abort_unless($mine || $can->can($r->user(), $org, 'approvals.decide') || $can->can($r->user(), $org, 'users.manage'), 403);

        $rows = DB::table('approval_requests')->where('organization_id', $org)->orderByRaw("status = 'pending' desc")->orderByDesc('created_at')->limit(100)->get();
        $decisions = DB::table('approval_decisions')->whereIn('approval_request_id', $rows->pluck('id'))->orderBy('created_at')->get()->groupBy('approval_request_id');

        return view('admin.approvals.index', [
            'rows' => $rows, 'decisions' => $decisions, 'svc' => $this->svc, 'org' => $org, 'types' => ApprovalService::TYPES,
            'flows' => collect(ApprovalService::TYPES)->map(fn ($l, $t) => collect($this->svc->steps($org, $t))->pluck('permission')->all()),
            'permissions' => PermissionCatalog::ALL, 'canConfigure' => $can->can($r->user(), $org, 'users.manage'),
        ]);
    }

    public function decide(Request $r, string $approval)
    {
        $org = $this->orgId($r);
        $d = $this->validateAr($r, ['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:500'], ['reason' => 'السبب']);
        $this->svc->decide($org, $approval, $d['decision'], $d['reason'] ?? null, $r->user());

        return back()->with('ok', $d['decision'] === 'approve' ? 'تم تسجيل الموافقة.' : 'تم الرفض.');
    }

    public function configure(Request $r)
    {
        $org = $this->allow($r, 'users.manage');
        $d = $this->validateAr($r, ['type' => 'required|string', 'steps' => 'nullable|array|max:5', 'steps.*' => 'nullable|string|max:80']);
        $this->svc->configure($org, $d['type'], $d['steps'] ?? [], $r->user());

        return back()->with('ok', 'تم حفظ خطوات الموافقة.');
    }
}
