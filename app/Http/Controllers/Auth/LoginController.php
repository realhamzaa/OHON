<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\Services\AccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request, AccountService $accounts)
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:255'], 'password' => ['required', 'string']], [
            'login.required' => 'أدخل اسم المستخدم أو البريد الإلكتروني.',
            'password.required' => 'أدخل كلمة المرور.',
        ]);
        $login = mb_strtolower(trim($data['login']));
        $field = str_contains($login, '@') ? 'email' : 'username'; // username or email
        $throttleKey = $login.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages(['login' => 'محاولات كثيرة. حاول بعد دقيقة.']);
        }

        $user = User::where($field, $login)->first();

        if (! Auth::attempt([$field => $login, 'password' => $data['password'], 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            $accounts->recordAttempt($login, false, $user, $request);
            throw ValidationException::withMessages(['login' => 'بيانات الدخول غير صحيحة أو الحساب غير مفعّل.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->forget(['current_org_id', 'current_center_membership_id']);
        Auth::user()->forceFill(['last_login_at' => now()])->save();
        $accounts->recordAttempt($login, true, Auth::user(), $request);

        return redirect()->intended(\App\Support\Home::url(Auth::user()));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
