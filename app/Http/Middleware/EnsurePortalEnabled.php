<?php

namespace App\Http\Middleware;

use App\Modules\Portal\Services\PortalService;
use Closure;
use Illuminate\Http\Request;

/** Portal is off by default. In "lan" mode only devices on a private/local network address may use it. */
class EnsurePortalEnabled
{
    public function handle(Request $request, Closure $next)
    {
        $mode = PortalService::mode();
        abort_if($mode === 'off', 404);
        if ($mode === 'lan') {
            $ip = (string) $request->ip();
            $public = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            abort_if($public, 403, 'هذه البوابة متاحة داخل الشبكة المحلية فقط.');
        }

        return $next($request);
    }
}
