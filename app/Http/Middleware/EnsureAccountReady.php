<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signed-in users must be active and must have replaced a temporary password. */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'الحساب غير مفعّل.'], 401)
                : redirect()->route('login');
        }
        if ($user->must_change_password) {
            return $request->expectsJson()
                ? response()->json(['message' => 'يجب تغيير كلمة المرور أولاً.'], 403)
                : redirect()->route('password.change');
        }
        abort_unless(app(\App\Modules\Core\Services\CanonicalOrganization::class)->get(), 503);

        return $next($request);
    }
}
