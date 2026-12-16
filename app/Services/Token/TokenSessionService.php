<?php

namespace App\Services\Token;

use App\Enums\TokenStatus;
use App\Models\Token;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Manages HttpOnly encrypted cookie token persistence for SSR Blade and first-party APIs.
 */
class TokenSessionService
{
    public function __construct(
        private readonly TokenService $tokenService,
    ) {}

    public function getCodeFromRequest(Request $request): ?string
    {
        $raw = $request->header('X-Access-Token');

        if (! is_string($raw) || trim($raw) === '') {
            $raw = $request->cookie($this->cookieName());
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $normalized = $this->tokenService->normalizeCode($raw);

        return $normalized !== '' ? $normalized : null;
    }

    public function resolveActiveToken(Request $request): ?Token
    {
        $code = $this->getCodeFromRequest($request);
        if ($code === null) {
            return null;
        }

        $token = $this->tokenService->findAndSyncExpiration($code);

        if (! $token || $token->status !== TokenStatus::Active) {
            return null;
        }

        return $token;
    }

    /**
     * Resolves any non-expired, non-revoked token in the current session
     * (Active OR Exhausted AI quota while still within expires_at validity).
     */
    public function resolveNonExpiredToken(Request $request): ?Token
    {
        $code = $this->getCodeFromRequest($request);
        if ($code === null) {
            return null;
        }

        $token = $this->tokenService->findAndSyncExpiration($code);

        if (! $token || ! in_array($token->status, [TokenStatus::Active, TokenStatus::Exhausted], true)) {
            return null;
        }

        return $token;
    }

    public function makeCookie(string $rawCode, ?Request $request = null): Cookie
    {
        $normalized = $this->tokenService->normalizeCode($rawCode);
        $minutes = (int) config('aiketawa.token.cookie_ttl_minutes', 60 * 24 * 30);
        $isSecure = app()->isProduction() || ($request?->isSecure() ?? false);

        return cookie()->make(
            name: $this->cookieName(),
            value: $normalized,
            minutes: $minutes,
            path: '/',
            domain: config('session.domain'),
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    public function forgetCookie(): Cookie
    {
        return cookie()->forget(
            name: $this->cookieName(),
            path: '/',
            domain: config('session.domain'),
        );
    }

    public function cookieName(): string
    {
        return (string) config('aiketawa.token.cookie_name', 'aiketawa_token');
    }
}
