<?php

namespace App\Http\Middleware;

use App\Support\Home;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The /admin area is for accounts that work across the whole organization. Center-limited accounts never enter it. */
class EnsureOrgWide
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! Home::isOrgWide($user)) {
            if ($request->isMethod('GET') && Home::centerMembership($user)) {
                return redirect()->route('center.home');
            }
            abort(403);
        }

        return $next($request);
    }
}
