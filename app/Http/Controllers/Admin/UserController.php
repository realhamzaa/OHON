<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Access\Services\EmployeeProfile;
use App\Modules\Approvals\Services\OperationPolicies;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Modules\Access\Models\Membership;
use App\Modules\Access\Services\AccessService;
use App\Modules\Access\Services\AccountService;
use App\Modules\Access\Services\RoleTemplates;
use App\Modules\Access\Services\UsernameRule;
use App\Modules\Core\Models\Center;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends AdminController
{
    public function __construct(private AccountService $accounts, private AccessService $audit) {}

    private function member(Request $r, User $user): Membership
    {
        $m = Membership::with('role')->where('organization_id', $this->orgId($r))->where('user_id', $user->id)->orderByRaw('center_id is null')->first();
        abort_unless($m, 404);

        return $m;
    }

    public function index(Request $r)
    {
        $org = $this->allow($r, 'users.manage');
        $filters = $r->validate(['q' => 'nullable|string|max:150', 'sort' => 'nullable|in:name,recent']);
        $q = trim($filters['q'] ?? '');
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';
        $rows = Membership::with(['user', 'role', 'center'])->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $org)
            ->when($q !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereRaw("lower(users.name) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower(users.username) like ? escape '!'", [$pattern])
                ->orWhereRaw("lower(users.email) like ? escape '!'", [$pattern])))
            ->when(($filters['sort'] ?? '') === 'recent', fn ($query) => $query->orderByRaw('users.last_login_at is null')->orderByDesc('users.last_login_at'))
            ->orderBy('users.name')->orderBy('memberships.id')->simplePaginate(25, ['memberships.*'])->withQueryString();

        return view('admin.users.index', [
            'rows' => $rows, 'templates' => RoleTemplates::TEMPLATES, 'organization'=>$org,
            'centers' => Center::where('organization_id', $org)->where('is_active', true)->get(),
        ]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'users.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:50', function ($attribute,$value,$fail) {
                if (UsernameRule::error(mb_strtolower(trim((string)$value)))) { $fail(__('اسم المستخدم غير صالح أو مستخدم مسبقًا.')); }
            }],
            'template' => ['required', 'in:'.implode(',', array_keys(RoleTemplates::TEMPLATES))],
            'center_id' => ['required','uuid',Rule::exists('centers','id')->where('organization_id',$org)->where('is_active',true)->whereNull('deleted_at')],
            'password' => ['required','string',Password::min(8)],
        ]);
        $username=isset($d['username']) ? mb_strtolower(trim($d['username'])) : null;
        if ($username && UsernameRule::error($username)) {
            throw ValidationException::withMessages(['username'=>__('اسم المستخدم غير صالح أو مستخدم مسبقًا.')]);
        }
        $profile=EmployeeProfile::fromRequest($r,$org);
        $role=RoleTemplates::ensure($org,$d['template']);
        $payload=['profile'=>$profile,'role_id'=>$role->id,'credentials'=>['email'=>mb_strtolower($d['email']),
            'username'=>$username,'password'=>Hash::make($d['password']),
            'organization_wide'=>!in_array($d['template'],['center_manager','distribution_clerk','supervisor'],true)]];
        $result=app(OperationPolicies::class)->execute($org,'employee_add',$payload,$r->user(),$d['center_id']);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم إنشاء الموظف. سيُطلب منه تغيير كلمة المرور عند أول دخول.');
    }

    public function photo(Request $request, User $user)
    {
        $organization = $this->allow($request,'users.manage');
        $this->member($request,$user);

        return EmployeeProfile::photo($user,$organization);
    }

    public function updateProfile(Request $request, User $user)
    {
        $org=$this->allow($request,'users.manage');
        $membership=$this->member($request,$user);
        abort_unless($membership->center_id,422,__('أضف الموظف إلى مركز أولًا.'));
        $profile=EmployeeProfile::fromRequest($request,$org,$user);
        $result=app(OperationPolicies::class)->execute($org,'employee_edit',['employee_id'=>$user->id,'profile'=>$profile],
            $request->user(),$membership->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم حفظ بيانات الموظف.');
    }

    public function updateRole(Request $request, User $user)
    {
        $org=$this->allow($request,'users.manage');
        $membership=$this->member($request,$user);
        abort_unless($membership->center_id,422);
        $key=$request->validate(['template'=>['required',Rule::in(array_keys(RoleTemplates::TEMPLATES))]])['template'];
        $role=RoleTemplates::ensure($org,$key);
        $result=app(OperationPolicies::class)->execute($org,'employee_role',['employee_id'=>$user->id,'role_id'=>$role->id],
            $request->user(),$membership->center_id);

        return back()->with('ok',$result['pending'] ? 'أُرسل الطلب للموافقة.' : 'تم تغيير الدور.');
    }

    public function show(Request $r, User $user)
    {
        $org = $this->allow($r, 'users.manage');
        $m = $this->member($r, $user);

        return view('admin.users.show', [
            'u' => $user, 'm' => $m, 'templates'=>RoleTemplates::TEMPLATES,
            'sessions' => DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get(),
            'attempts' => DB::table('login_attempts')->where('user_id', $user->id)->orWhere('email', mb_strtolower($user->email))->orderByDesc('created_at')->limit(15)->get(),
        ]);
    }

    public function deactivate(Request $r, User $user)
    {
        $this->allow($r, 'users.manage');
        $this->member($r, $user);
        if ($user->id === $r->user()->id) {
            throw ValidationException::withMessages(['user' => 'لا يمكنك تعطيل حسابك بنفسك.']);
        }
        $this->accounts->deactivate($user, $r->user());

        return back()->with('ok', 'تم تعطيل الحساب وإنهاء كل جلساته.');
    }

    public function reactivate(Request $r, User $user)
    {
        $this->allow($r, 'users.manage');
        $this->member($r, $user);
        $this->accounts->reactivate($user, $r->user());

        return back()->with('ok', 'تم تفعيل الحساب.');
    }

    public function terminateSessions(Request $r, User $user)
    {
        $this->allow($r, 'users.manage');
        $this->member($r, $user);
        $n = $this->accounts->terminateSessions($user, $user->id === $r->user()->id ? $r->session()->getId() : null);

        return back()->with('ok', "تم إنهاء {$n} جلسة.");
    }

    public function terminateSession(Request $r, User $user, string $session)
    {
        $this->allow($r, 'users.manage');
        $this->member($r, $user);
        DB::table('sessions')->where('id', $session)->where('user_id', $user->id)->delete();

        return back()->with('ok', 'تم إنهاء الجلسة.');
    }

    public function resetPassword(Request $r, User $user)
    {
        $this->allow($r, 'users.manage');
        $this->member($r, $user);
        $d = $this->validateAr($r, ['password' => ['required', 'string', Password::min(8)]], ['password' => 'كلمة المرور المؤقتة']);
        $user->forceFill(['password' => $d['password'], 'must_change_password' => true])->save();
        $this->accounts->terminateSessions($user);
        $this->audit->audit($r->user(), $this->orgId($r), 'user.password_reset', 'User', (string) $user->id);

        return back()->with('ok', 'تم تعيين كلمة مرور مؤقتة وإنهاء الجلسات.');
    }
}
