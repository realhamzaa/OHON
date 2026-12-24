<?php

namespace App\Http\Middleware;

use App\Support\Home;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** /center pages: only a center manager, and only for the ONE center in their membership. */
class EnsureCenterManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $m = $request->user() ? Home::centerMembership($request->user()) : null;
        abort_unless($m, 403);
        $request->attributes->set('center_membership', $m);
        view()->share('centerChoices', \App\Support\Home::centerMemberships($request->user()));
        view()->share('currentCenterMembership', $m);

        return $next($request);
    }
}
