<?php

namespace App\Http\Middleware;

use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the CMS global access toggle (open_landing vs full_token_gated) across both Web and API routes.
 */
class EnsureGlobalAccessMode
{
    public function __construct(
        private readonly SiteSettingService $settingService,
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settingService->isFullTokenGated()) {
            return $next($request);
        }

        if ($this->tokenSessionService->resolveActiveToken($request) !== null) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'Akses platform memerlukan kode token aktif.',
                'code' => 'token_required',
            ], 403);
        }

        return redirect()->route('token.gate');
    }
}
