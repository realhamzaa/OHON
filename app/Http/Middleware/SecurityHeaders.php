<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser hardening headers for every web response. Pages for signed-in users are never cached. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        if (!$h->has('Referrer-Policy')) {
            $h->set('Referrer-Policy', 'same-origin');
        }
        $h->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()'); // camera is used by QR scanning at the POS
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=15552000');
        }
        if ($request->user() || $request->is('portal', 'portal/*', 'verify/*')) {
            $h->set('Cache-Control', 'no-store, private'); // do not keep personal data in the browser cache
        }

        return $response;
    }
}
