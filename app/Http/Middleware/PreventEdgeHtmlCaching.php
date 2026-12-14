<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prevents CDN/edge proxies (e.g. Cloudflare) from caching dynamic SSR HTML responses
 * that depend on token cookies or global access mode toggles.
 */
class PreventEdgeHtmlCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response->headers->has('Cache-Control') || str_contains((string) $response->headers->get('Cache-Control'), 'no-cache')) {
            $response->headers->set('Cache-Control', 'private, no-store, must-revalidate');
        }

        $response->headers->set('Vary', 'Cookie, Accept-Encoding', false);

        return $response;
    }
}
