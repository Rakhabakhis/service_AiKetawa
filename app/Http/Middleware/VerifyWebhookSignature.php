<?php

namespace App\Http\Middleware;

use App\Services\Content\SiteSettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates HMAC-SHA256 webhook signatures with replay window and optional IP allowlist.
 * Signature format: hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret)
 */
class VerifyWebhookSignature
{
    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $allowedIps = $this->settingService->getVasAllowedIps();
        if ($allowedIps !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            return response()->json([
                'message' => 'IP pengirim tidak terdaftar pada allowlist VAS.',
                'code' => 'ip_not_allowed',
            ], 403);
        }

        $secret = $this->settingService->getVasWebhookSecret();
        if ($secret === '') {
            return response()->json([
                'message' => 'Webhook secret belum dikonfigurasi.',
                'code' => 'webhook_unconfigured',
            ], 503);
        }

        $timestamp = $request->header('X-Webhook-Timestamp');
        $signature = $request->header('X-Webhook-Signature');

        if (! is_string($timestamp) || ! ctype_digit($timestamp) || ! is_string($signature) || $signature === '') {
            return response()->json([
                'message' => 'Header otentikasi webhook tidak lengkap.',
                'code' => 'invalid_signature',
            ], 401);
        }

        $tolerance = (int) config('aiketawa.webhook.timestamp_tolerance_seconds', 300);
        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return response()->json([
                'message' => 'Timestamp webhook kedaluwarsa.',
                'code' => 'expired_timestamp',
            ], 401);
        }

        $payload = "{$timestamp}." . $request->getContent();
        $expected = hash_hmac('sha256', $payload, $secret);
        $provided = str_starts_with($signature, 'sha256=')
            ? substr($signature, 7)
            : $signature;

        if (! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Signature webhook tidak valid.',
                'code' => 'invalid_signature',
            ], 401);
        }

        return $next($request);
    }
}
