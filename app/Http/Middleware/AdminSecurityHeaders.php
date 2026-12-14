<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces no-index headers, cache prevention, and optional Cloudflare Access origin checks on admin routes.
 */
class AdminSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('aiketawa.cloudflare.access_enabled')) {
            $hasCfAssertion = filled($request->header('Cf-Access-Jwt-Assertion'));

            if (! $hasCfAssertion) {
                abort(404);
            }
        }

        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }
}
