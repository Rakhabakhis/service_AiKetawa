<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires Cloudflare Turnstile challenge after repeated failed token verifications from the same IP.
 */
class VerifyTurnstile
{
    public static function failureCacheKey(string $ip): string
    {
        return "throttle:token_verify_fail:{$ip}";
    }

    public static function requiresChallenge(string $ip): bool
    {
        if (! config('aiketawa.cloudflare.turnstile_enabled')) {
            return false;
        }

        $threshold = (int) config('aiketawa.cloudflare.turnstile_failure_threshold', 3);

        return (int) Cache::get(self::failureCacheKey($ip), 0) >= $threshold;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();

        if (! self::requiresChallenge($ip)) {
            return $next($request);
        }

        $token = (string) $request->input('cf_turnstile_response', '');
        if ($token === '') {
            return response()->json([
                'message' => 'Verifikasi keamanan (Turnstile) diperlukan karena percobaan berulang.',
                'code' => 'turnstile_required',
                'turnstile_required' => true,
            ], 422);
        }

        $secret = (string) config('aiketawa.cloudflare.turnstile_secret_key');
        if ($secret === '') {
            return $next($request);
        }

        $response = Http::timeout(5)
            ->asForm()
            ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ]);

        if (! $response->successful() || ! (bool) $response->json('success')) {
            return response()->json([
                'message' => 'Verifikasi Turnstile tidak valid. Silakan coba lagi.',
                'code' => 'turnstile_failed',
                'turnstile_required' => true,
            ], 422);
        }

        return $next($request);
    }
}
