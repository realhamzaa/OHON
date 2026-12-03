<?php

namespace App\Http\Controllers\Center;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Imports\Services\Csv;
use App\Support\Labels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Workspace of a center manager. EVERY query here is filtered by the center of the manager's
 * membership (never by an id sent from the browser), so other centers are simply invisible.
 */
class CenterController extends Controller
{
    public function __construct(private AccessService $audit) {}

    private function m(Request $r): Membership
    {
        return $r->attributes->get('center_membership');
    }

    public function home(Request $r)
    {
        $m = $this->m($r);
        $rows = DB::table('distribution_assignments as a')
            ->join('entitlements as e', 'e.id', '=', 'a.entitlement_id')
            ->join('campaigns as c', 'c.id', '=', 'a.campaign_id')
            ->where('a.center_id', $m->center_id)->where('a.organization_id', $m->organization_id)
            ->selectRaw('c.id as cid, c.name as cname, c.status as cstatus, e.status as estatus, count(*) as n')
            ->groupBy('c.id', 'c.name', 'c.status', 'e.status')->get();
        $campaigns = [];
        foreach ($rows as $row) {
            $campaigns[$row->cid] ??= ['name' => $row->cname, 'status' => Labels::get(Labels::CAMPAIGN, $row->cstatus), 'total' => 0, 'by' => []];
            $campaigns[$row->cid]['total'] += $row->n;
            $campaigns[$row->cid]['by'][Labels::get(Labels::ENTITLEMENT, $row->estatus)] = $row->n;
        }

        $receipts = DB::table('distribution_receipts as r')->leftJoin('users as u', 'u.id', '=', 'r.recorded_by')
            ->where('r.center_id', $m->center_id)->where('r.organization_id', $m->organization_id)
            ->orderByDesc('r.created_at')->limit(15)->get(['r.recipient_name', 'r.is_proxy', 'r.created_at', 'u.name as clerk']);

        return view('center.home', [
            'center' => $m->center, 'campaigns' => $campaigns, 'receipts' => $receipts,
            'staffCount' => Membership::where('center_id', $m->center_id)->where('is_active', true)->count(),
        ]);
    }

    private function entitlementQuery(Membership $m)
    {
        return DB::table('distribution_assignments as a')
            ->join('entitlements as e', 'e.id', '=', 'a.entitlement_id')
            ->join('campaigns as c', 'c.id', '=', 'a.campaign_id')
            ->leftJoin('beneficiaries as b', 'b.id', '=', 'e.beneficiary_id')
            ->leftJoin('household_members as hm', function ($j) {
                $j->on('hm.household_id', '=', 'e.household_id')->where('hm.is_head', true)->whereNull('hm.left_at');
            })
            ->leftJoin('beneficiaries as hb', 'hb.id', '=', 'hm.beneficiary_id')
            ->where('a.center_id', $m->center_id)->where('a.organization_id', $m->organization_id)
            ->selectRaw('e.id as eid, c.name as campaign, e.status as status, coalesce(b.full_name, hb.full_name) as name, coalesce(b.national_id, hb.national_id) as nid')
            ->orderBy('c.name')->orderByRaw('coalesce(b.full_name, hb.full_name)');
    }

    public function beneficiaries(Request $r)
    {
        $m = $this->m($r);
        $q = $this->entitlementQuery($m);
        if (($term = trim((string) $r->query('q'))) !== '') {
            $like = '%' . str_replace(['%', '_'], ['', ''], $term) . '%';
            $q->where(fn ($w) => $w->whereRaw('coalesce(b.full_name, hb.full_name) like ?', [$like])->orWhereRaw('coalesce(b.national_id, hb.national_id) like ?', [$like]));
        }

        if ($r->query('format') === 'csv') {
            $rows = $q->get()->map(fn ($x) => [$x->name, $x->nid, $x->campaign, Labels::get(Labels::ENTITLEMENT, $x->status)]);

            return response(Csv::build(['الاسم', 'رقم الهوية', 'الحملة', 'الحالة'], $rows), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="center-beneficiaries.csv"']);
        }

        return view('center.beneficiaries', ['center' => $m->center, 'rows' => $q->paginate(25)->withQueryString(), 'term' => $term]);
    }

    public function receiptsCsv(Request $r)
    {
        $m = $this->m($r);
        $rows = DB::table('distribution_receipts as r')->join('campaigns as c', 'c.id', '=', 'r.campaign_id')->leftJoin('users as u', 'u.id', '=', 'r.recorded_by')
            ->where('r.center_id', $m->center_id)->where('r.organization_id', $m->organization_id)
            ->orderByDesc('r.created_at')->get(['r.created_at', 'c.name as campaign', 'r.recipient_name', 'r.recipient_national_id', 'r.is_proxy', 'u.name as clerk'])
            ->map(fn ($x) => [$x->created_at, $x->campaign, $x->recipient_name, $x->recipient_national_id, $x->is_proxy ? 'نعم' : 'لا', $x->clerk]);

        return response(Csv::build(['التاريخ', 'الحملة', 'المستلم', 'هوية المستلم', 'بالوكالة', 'الموظف'], $rows), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="center-receipts.csv"']);
    }

    public function stock(Request $r)
    {
        $m = $this->m($r);
        $rows = DB::table('stock_batches as b')->join('stock_items as i', 'i.id', '=', 'b.stock_item_id')->join('warehouses as w', 'w.id', '=', 'b.warehouse_id')
            ->where('w.center_id', $m->center_id)->where('w.organization_id', $m->organization_id)->where('b.status', 'ok')
            ->groupBy('i.id', 'i.name', 'i.unit', 'i.low_stock_threshold')
            ->selectRaw('i.name, i.unit, i.low_stock_threshold as low, sum(b.quantity) as qty')->orderBy('i.name')->get();

        return view('center.stock', ['center' => $m->center, 'rows' => $rows]);
    }

    // ---------- staff of this center ----------

    public function staff(Request $r)
    {
        $m = $this->m($r);
        $rows = Membership::with(['user', 'role'])->where('center_id', $m->center_id)->where('organization_id', $m->organization_id)->get()->sortBy(fn ($x) => $x->user->name);

        return view('center.staff', ['center' => $m->center, 'rows' => $rows, 'me' => $r->user()->id]);
    }

    public function storeStaff(Request $r)
    {
        $m = $this->m($r);
        $d = $r->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'username' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'string', Password::min(8)],
        ], [], ['name' => 'الاسم', 'email' => 'البريد الإلكتروني', 'username' => 'اسم المستخدم', 'password' => 'كلمة المرور المؤقتة']);

        $username = ! empty($d['username']) ? mb_strtolower(trim($d['username'])) : null;
        if ($username && \App\Modules\Access\Services\UsernameRule::error($username)) {
            throw ValidationException::withMessages(['username' => 'اسم المستخدم: 3-30 حرفاً إنجليزياً صغيراً أو أرقاماً أو . _ - ، وغير مستخدم مسبقاً.']);
        }

        DB::transaction(function () use ($r, $m, $d, $username) {
            $user = User::create(['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => $d['password']]);
            $user->forceFill(['username' => $username, 'must_change_password' => true])->save();
            // The role and the center are fixed here. The browser cannot choose them.
            $role = RoleTemplates::ensure($m->organization_id, 'distribution_clerk');
            Membership::create(['user_id' => $user->id, 'organization_id' => $m->organization_id, 'center_id' => $m->center_id, 'role_id' => $role->id]);
            $this->audit->audit($r->user(), $m->organization_id, 'user.created', 'User', (string) $user->id, null, ['role' => $role->slug, 'center_id' => $m->center_id, 'by' => 'center_manager']);
        });

        return back()->with('ok', 'تم إنشاء موظف التوزيع. سيُطلب منه تغيير كلمة المرور عند أول دخول.');
    }

    /** Only clerks of THIS center, and only accounts that belong to nothing else. */
    private function clerk(Request $r, int $userId): Membership
    {
        $m = $this->m($r);
        $target = Membership::with('role')->where('user_id', $userId)->where('center_id', $m->center_id)->where('organization_id', $m->organization_id)->first();
        abort_unless($target && $target->role->slug === 'distribution_clerk' && $userId !== $r->user()->id, 404);
        abort_if(Membership::where('user_id', $userId)->where('id', '!=', $target->id)->exists(), 403);

        return $target;
    }

    public function setActive(Request $r, int $user, string $state)
    {
        abort_unless(in_array($state, ['on', 'off'], true), 404);
        $t = $this->clerk($r, $user);
        $t->forceFill(['is_active' => $state === 'on'])->save();
        $this->audit->audit($r->user(), $t->organization_id, $state === 'on' ? 'user.reactivated' : 'user.deactivated', 'User', (string) $user, null, ['by' => 'center_manager']);

        return back()->with('ok', $state === 'on' ? 'تم تفعيل الموظف.' : 'تم إيقاف الموظف.');
    }

    public function resetPassword(Request $r, int $user)
    {
        $t = $this->clerk($r, $user);
        $d = $r->validate(['password' => ['required', 'string', Password::min(8)]], [], ['password' => 'كلمة المرور المؤقتة']);
        User::findOrFail($user)->forceFill(['password' => $d['password'], 'must_change_password' => true])->save();
        $this->audit->audit($r->user(), $t->organization_id, 'user.password_reset', 'User', (string) $user, null, ['by' => 'center_manager']);

        return back()->with('ok', 'تم تعيين كلمة مرور مؤقتة. سيُطلب منه تغييرها عند الدخول.');
    }
}
