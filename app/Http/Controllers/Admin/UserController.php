<?php

namespace App\Http\Controllers\Admin;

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
        $m = Membership::with('role')->where('organization_id', $this->orgId($r))->where('user_id', $user->id)->first();
        abort_unless($m, 404);

        return $m;
    }

    public function index(Request $r)
    {
        $org = $this->allow($r, 'users.manage');
        $rows = Membership::with(['user', 'role', 'center'])->where('organization_id', $org)->get()->sortBy(fn ($m) => $m->user->name);

        return view('admin.users.index', [
            'rows' => $rows, 'templates' => RoleTemplates::TEMPLATES,
            'centers' => Center::where('organization_id', $org)->where('is_active', true)->get(),
        ]);
    }

    public function store(Request $r)
    {
        $org = $this->allow($r, 'users.manage');
        $d = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'username' => ['nullable', 'string', 'max:50'],
            'template' => ['required', 'in:'.implode(',', array_keys(RoleTemplates::TEMPLATES))],
            'center_id' => ['nullable', 'uuid', Rule::exists('centers', 'id')->where('organization_id', $org)],
            'password' => ['required', 'string', Password::min(8)],
        ], ['name' => 'الاسم', 'email' => 'البريد الإلكتروني', 'username' => 'اسم المستخدم', 'template' => 'الدور', 'center_id' => 'المركز', 'password' => 'كلمة المرور المؤقتة']);

        if ($d['template'] === 'center_manager' && empty($d['center_id'])) {
            throw ValidationException::withMessages(['center_id' => 'مدير المركز يجب أن يُربط بمركز محدد.']);
        }

        $username = ! empty($d['username']) ? mb_strtolower(trim($d['username'])) : null;
        if ($username && ($err = UsernameRule::error($username))) {
            throw ValidationException::withMessages(['username' => 'اسم المستخدم: 3-30 حرفاً إنجليزياً صغيراً أو أرقاماً أو . _ - ، وغير مستخدم مسبقاً.']);
        }

        DB::transaction(function () use ($r, $org, $d, $username) {
            $user = User::create(['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => $d['password']]);
            $user->forceFill(['username' => $username, 'must_change_password' => true])->save();
            $role = RoleTemplates::ensure($org, $d['template']);
            Membership::create(['user_id' => $user->id, 'organization_id' => $org, 'center_id' => $d['center_id'] ?? null, 'role_id' => $role->id]);
            $this->audit->audit($r->user(), $org, 'user.created', 'User', (string) $user->id, null, ['role' => $role->slug, 'center_id' => $d['center_id'] ?? null]);
        });

        return back()->with('ok', 'تم إنشاء الموظف. سيُطلب منه تغيير كلمة المرور عند أول دخول.');
    }

    public function show(Request $r, User $user)
    {
        $org = $this->allow($r, 'users.manage');
        $m = $this->member($r, $user);

        return view('admin.users.show', [
            'u' => $user, 'm' => $m,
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
