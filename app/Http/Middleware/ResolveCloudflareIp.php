<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the real visitor IP from Cloudflare's CF-Connecting-IP header
 * only when the immediate connection comes from a configured trusted proxy.
 */
class ResolveCloudflareIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isFromTrustedProxy()) {
            $cfIp = $request->header('CF-Connecting-IP');

            if (is_string($cfIp) && filter_var($cfIp, FILTER_VALIDATE_IP)) {
                $request->server->set('REMOTE_ADDR', $cfIp);
            }
        }

        return $next($request);
    }
}
