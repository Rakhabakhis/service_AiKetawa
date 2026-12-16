<?php

namespace App\Services\Vas;

use App\Services\Content\SiteSettingService;
use App\Services\Security\ExternalHttpsUrlValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Dispatches signed HMAC-SHA256 outbound callbacks and connection test pings to the external VAS Dashboard.
 */
class VasCallbackService
{
    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    /**
     * @return array{success: bool, status_code: ?int, latency_ms: int, response_preview: ?string, error: ?string}
     */
    public function sendTestPing(?string $overrideUrl = null): array
    {
        return $this->sendSignedWebhook(
            event: 'vas.ping',
            data: [
                'status' => 'connected',
                'message' => 'Test koneksi outbound bertanda tangan HMAC dari AI Ketawa CMS.',
            ],
            overrideUrl: $overrideUrl,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, status_code: ?int, latency_ms: int, response_preview: ?string, error: ?string}
     */
    public function sendSignedWebhook(string $event, array $data, ?string $overrideUrl = null): array
    {
        $url = trim((string) ($overrideUrl ?? $this->settingService->getVasCallbackUrl() ?? ''));
        if ($url === '') {
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => 0,
                'response_preview' => null,
                'error' => 'VAS Callback URL belum dikonfigurasi di Pengaturan Sistem & AI.',
            ];
        }

        if (! ExternalHttpsUrlValidator::isSafeForDispatch($url)) {
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => 0,
                'response_preview' => null,
                'error' => 'Callback URL wajib HTTPS eksternal yang valid (bukan localhost/IP privat).',
            ];
        }

        $timestamp = now()->timestamp;
        $rawBody = json_encode([
            'event' => $event,
            'sent_at' => now('Asia/Jakarta')->toIso8601String(),
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $headers = [
            'Accept' => 'application/json',
            'X-AiKetawa-Event' => $event,
            'X-Webhook-Timestamp' => (string) $timestamp,
        ];

        $secret = $this->settingService->getVasWebhookSecret();
        if ($secret !== '') {
            $headers['X-Webhook-Signature'] = 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
        }

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders($headers)
                ->withBody($rawBody, 'application/json')
                ->post($url);

            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $preview = mb_substr(trim((string) $response->body()), 0, 200);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'status_code' => $response->status(),
                    'latency_ms' => $latencyMs,
                    'response_preview' => $preview !== '' ? $preview : null,
                    'error' => "Endpoint VAS membalas HTTP {$response->status()}.",
                ];
            }

            return [
                'success' => true,
                'status_code' => $response->status(),
                'latency_ms' => $latencyMs,
                'response_preview' => $preview !== '' ? $preview : null,
                'error' => null,
            ];
        } catch (ConnectionException) {
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'response_preview' => null,
                'error' => 'Koneksi timeout atau host Callback VAS tidak dapat dijangkau.',
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'status_code' => null,
                'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'response_preview' => null,
                'error' => mb_substr($e->getMessage(), 0, 180),
            ];
        }
    }
}
