<?php

namespace App\Http\Controllers\Center;

use App\Modules\Access\Services\EmployeeProfile;
use App\Modules\Approvals\Services\OperationPolicies;
use Illuminate\Support\Facades\Hash;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Imports\Services\CenterExportData;
use App\Modules\Imports\Services\ExportData;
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
            ->orderByDesc('r.created_at')->limit(15)->get(['r.recipient_name', 'r.is_proxy', 'r.created_at', 'r.cancelled_at', 'u.name as clerk']);

        return view('center.home', [
            'center' => $m->center, 'campaigns' => $campaigns, 'receipts' => $receipts,
            'staffCount' => Membership::where('center_id', $m->center_id)->where('is_active', true)->count(),
        ]);
    }

    public function beneficiaries(Request $r)
    {
        $m = $this->m($r);
        $term = trim((string) $r->query('q'));
        if ($r->query('format') === 'csv') {
            return app(ExportData::class)->send($m->organization_id, 'center-beneficiaries', ['center_id' => $m->center_id, 'q' => $term], $r->user());
        }
        $rows = app(CenterExportData::class)->entitlements($m->organization_id, $m->center_id, $term)
            ->orderBy('c.name')->orderByRaw('coalesce(b.full_name, hb.full_name)')->paginate(25)->withQueryString();

        return view('center.beneficiaries', ['center' => $m->center, 'rows' => $rows, 'term' => $term]);
    }

    public function receiptsCsv(Request $r)
    {
        $m = $this->m($r);

        return app(ExportData::class)->send($m->organization_id, 'center-receipts', ['center_id' => $m->center_id], $r->user());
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

    // ---------- switching between the centers this user manages ----------

    public function switch(Request $r)
    {
        $d = $r->validate(['membership_id' => ['required', 'uuid']]);
        $ok = \App\Support\Home::centerMemberships($r->user())->contains('id', $d['membership_id']);
        abort_unless($ok, 403);
        $r->session()->put('current_center_membership_id', $d['membership_id']);

        return redirect()->route('center.home')->with('ok', 'تم تغيير المركز.');
    }

    // ---------- staff of this center ----------

    /** Roles a center manager may hand out here: center-level templates whose every permission they hold. */
    private function grantableRoles(Request $r): array
    {
        $m = $this->m($r);
        $out = [];
        foreach (['distribution_clerk', 'center_manager'] as $key) {
            $role = RoleTemplates::ensure($m->organization_id, $key);
            if ($this->audit->canGrantRole($r->user(), $m->organization_id, $m->center_id, $role)) {
                $out[$key] = $role;
            }
        }

        return $out;
    }

    private function roleFromInput(Request $r): Role
    {
        $key = (string) $r->input('role', 'distribution_clerk');
        $roles = $this->grantableRoles($r);
        if (! isset($roles[$key])) {
            throw ValidationException::withMessages(['role' => 'لا يمكنك منح هذا الدور: يتطلب صلاحيات لا تملكها أنت.']);
        }

        return $roles[$key];
    }

    public function staff(Request $r)
    {
        $m = $this->m($r);
        $rows = Membership::with(['user', 'role'])->where('center_id', $m->center_id)->where('organization_id', $m->organization_id)->get()->sortBy(fn ($x) => $x->user->name);

        return view('center.staff', ['center' => $m->center, 'rows' => $rows, 'me' => $r->user()->id, 'roles' => $this->grantableRoles($r),
            'accountScopes'=>Membership::whereIn('user_id',$rows->pluck('user_id'))->groupBy('user_id')->selectRaw('user_id,count(*) as total')->pluck('total','user_id')->map(fn ($count)=>(int)$count)]);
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
        $role = $this->roleFromInput($r); // the center is fixed by the server; the role is checked against what the manager holds

        $profile=EmployeeProfile::fromRequest($r,$m->organization_id);
        $credentials=['email'=>mb_strtolower($d['email']),'username'=>$username,'password'=>Hash::make($d['password'])];
        $result=app(OperationPolicies::class)->execute($m->organization_id,'employee_add',[
            'profile'=>$profile,'credentials'=>$credentials,'role_id'=>$role->id,
        ],$r->user(),$m->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم إنشاء الموظف. سيُطلب منه تغيير كلمة المرور عند أول دخول.');
    }

    public function staffPhoto(Request $request, int $user)
    {
        $membership = $this->target($request,$user);

        return EmployeeProfile::photo($membership->user,$membership->organization_id);
    }

    public function editStaff(Request $request,int $user)
    {
        $target=$this->target($request,$user);
        abort_if(Membership::where('user_id',$user)->where('id','!=',$target->id)->exists(),403);
        $profile=EmployeeProfile::fromRequest($request,$target->organization_id,$target->user);
        $result=app(OperationPolicies::class)->execute($target->organization_id,'employee_edit',[
            'employee_id'=>$user,'profile'=>$profile,
        ],$request->user(),$target->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ بيانات الموظف.');
    }

    /** Add an employee who already works in this organization (any center) to this center. No new account is created. */
    public function addExisting(Request $r)
    {
        $m = $this->m($r);
        $d = $r->validate(['login' => ['required', 'string', 'max:255']], [], ['login' => 'اسم المستخدم أو البريد']);
        $login = mb_strtolower(trim($d['login']));
        $user = User::where(str_contains($login, '@') ? 'email' : 'username', $login)->first();
        // Only people who already belong to THIS organization. The answer is the same whether or not the account exists elsewhere.
        $inOrg = $user && Membership::where('user_id', $user->id)->where('organization_id', $m->organization_id)->exists();
        if (! $inOrg) {
            throw ValidationException::withMessages(['login' => 'لا يوجد موظف بهذا الاسم في المنظمة.']);
        }
        if (Membership::where('user_id', $user->id)->where('organization_id', $m->organization_id)->where('center_id', $m->center_id)->exists()) {
            throw ValidationException::withMessages(['login' => 'هذا الموظف مضاف إلى مركزك مسبقاً.']);
        }
        $role = $this->roleFromInput($r);
        $result=app(OperationPolicies::class)->execute($m->organization_id,'employee_add',[
            'employee_id'=>$user->id,'role_id'=>$role->id,
        ],$r->user(),$m->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تمت إضافة الموظف إلى المركز.');
    }

    /** A membership of THIS center, not the manager's own, whose current role the manager is allowed to grant (so no one above them). */
    private function target(Request $r, int $userId): Membership
    {
        $m = $this->m($r);
        $t = Membership::with('role')->where('user_id', $userId)->where('center_id', $m->center_id)->where('organization_id', $m->organization_id)->first();
        abort_unless($t && $userId !== $r->user()->id, 404);
        abort_unless($this->audit->canGrantRole($r->user(), $m->organization_id, $m->center_id, $t->role), 403);

        return $t;
    }

    public function changeRole(Request $r, int $user)
    {
        $t = $this->target($r, $user);
        $role = $this->roleFromInput($r);
        $result=app(OperationPolicies::class)->execute($t->organization_id,'employee_role',[
            'employee_id'=>$user,'role_id'=>$role->id,
        ],$r->user(),$t->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم تغيير الدور.');
    }

    public function setActive(Request $r, int $user, string $state)
    {
        abort_unless(in_array($state, ['on', 'off'], true), 404);
        $t = $this->target($r, $user);
        $t->forceFill(['is_active' => $state === 'on'])->save(); // this center's membership only, never the whole account
        $this->audit->audit($r->user(), $t->organization_id, $state === 'on' ? 'membership.reactivated' : 'membership.deactivated', 'User', (string) $user, null, ['center_id' => $t->center_id, 'by' => 'center_manager']);

        return back()->with('ok', $state === 'on' ? 'تم تفعيل الموظف في هذا المركز.' : 'تم إيقاف الموظف في هذا المركز.');
    }

    /** Resetting a password changes a whole account, so it is allowed only for accounts that work nowhere else. */
    public function resetPassword(Request $r, int $user)
    {
        $t = $this->target($r, $user);
        abort_if(Membership::where('user_id', $user)->where('id', '!=', $t->id)->exists(), 403);
        $d = $r->validate(['password' => ['required', 'string', Password::min(8)]], [], ['password' => 'كلمة المرور المؤقتة']);
        User::findOrFail($user)->forceFill(['password' => $d['password'], 'must_change_password' => true])->save();
        $this->audit->audit($r->user(), $t->organization_id, 'user.password_reset', 'User', (string) $user, null, ['center_id' => $t->center_id, 'by' => 'center_manager']);

        return back()->with('ok', 'تم تعيين كلمة مرور مؤقتة. سيُطلب منه تغييرها عند الدخول.');
    }

    // ---------- settings and activity ----------

    public function settings(Request $r)
    {
        return view('center.settings', ['center' => $this->m($r)->center]);
    }

    /** Only operating details. Name, code and active state stay with the organization admin. */
    public function saveSettings(Request $r)
    {
        $m = $this->m($r);
        $d = $r->validate([
            'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:300'],
            'operating_hours' => ['nullable', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['phone' => 'الهاتف', 'address' => 'العنوان', 'operating_hours' => 'ساعات العمل', 'notes' => 'ملاحظات']);
        $c = $m->center;
        $old = $c->only(array_keys($d));
        $c->forceFill($d)->save();
        $this->audit->audit($r->user(), $m->organization_id, 'center.settings_updated', 'Center', (string) $c->id, $old, $d + ['center_id' => $c->id]);

        return back()->with('ok', 'تم حفظ إعدادات المركز.');
    }

    /** Actions on this center, with the real employee who did them. Read only. */
    public function activity(Request $r)
    {
        $m = $this->m($r);
        $events = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.organization_id', $m->organization_id)
            ->where('a.new_values->center_id', $m->center_id)
            ->where('a.action', '!=', 'entitlement.delivery_recorded')
            ->select('a.id', 'a.action', 'a.created_at', 'u.name as who');

        // Receipts retain the center and actor for deliveries recorded before audit metadata included them.
        $deliveries = DB::table('distribution_receipts as r')->leftJoin('users as u', 'u.id', '=', 'r.recorded_by')
            ->where('r.organization_id', $m->organization_id)->where('r.center_id', $m->center_id)
            ->select('r.id')->selectRaw('? as action', ['entitlement.delivery_recorded'])
            ->addSelect('r.created_at', 'u.name as who');

        $rows = DB::query()->fromSub($events->unionAll($deliveries), 'activity')
            ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(30);

        return view('center.activity', ['center' => $m->center, 'rows' => $rows]);
    }
}
