<?php

namespace App\Http\Middleware;

use App\Exceptions\TokenUnavailableException;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use App\Services\Token\TokenSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Handles optional ?token=CODE magic-link auto-login (when enabled in CMS)
 * and enforces global access mode (open_landing vs full_token_gated) across Web & API routes.
 */
class EnsureGlobalAccessMode
{
    public function __construct(
        private readonly SiteSettingService $settingService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly TokenService $tokenService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->isMethod('GET')
            && ! $request->is('api/*')
            && ! $request->expectsJson()
            && $request->filled('token')
            && $this->settingService->isVasMagicLinkAutoLoginEnabled()
        ) {
            return $this->handleMagicLinkQuery($request);
        }

        if (! $this->settingService->isFullTokenGated()) {
            return $next($request);
        }

        if ($this->tokenSessionService->resolveNonExpiredToken($request) !== null) {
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

    private function handleMagicLinkQuery(Request $request): Response
    {
        $rawToken = trim((string) $request->query('token', ''));
        $cleanQuery = $request->except(['token', 'token_link_error']);
        $cleanUrl = $request->url() . ($cleanQuery !== [] ? '?' . http_build_query($cleanQuery) : '');
        $ip = (string) $request->ip();
        $throttleKey = 'magic-token-verify:' . sha1($ip);

        if ($rawToken === '' || RateLimiter::tooManyAttempts($throttleKey, 15)) {
            $fallbackTarget = $this->settingService->isFullTokenGated() ? route('token.gate') : $cleanUrl;

            return redirect()->to($fallbackTarget);
        }

        try {
            $token = $this->tokenService->verify($rawToken);
            RateLimiter::clear($throttleKey);

            return redirect()
                ->to($cleanUrl)
                ->withCookie($this->tokenSessionService->makeCookie($token->code, $request));
        } catch (TokenUnavailableException) {
            RateLimiter::hit($throttleKey, 60);
            $fallbackTarget = $this->settingService->isFullTokenGated()
                ? route('token.gate', ['token_link_error' => '1'])
                : ($cleanUrl . ($cleanQuery === [] ? '?token_link_error=1' : '&token_link_error=1'));

            return redirect()->to($fallbackTarget);
        }
    }
}
