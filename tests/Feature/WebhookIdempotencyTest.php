<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookTokenJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('aiketawa.webhook.secret', 'super-secret-webhook-key');
        Config::set('aiketawa.webhook.timestamp_tolerance_seconds', 300);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{raw: string, headers: array<string, string>}
     */
    private function signPayload(array $payload, ?int $timestamp = null): array
    {
        $ts = $timestamp ?? now()->timestamp;
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', "{$ts}.{$raw}", 'super-secret-webhook-key');

        return [
            'raw' => $raw,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Webhook-Timestamp' => (string) $ts,
                'X-Webhook-Signature' => "sha256={$sig}",
            ],
        ];
    }

    public function test_webhook_rejects_invalid_signature_and_expired_timestamp(): void
    {
        $payload = [
            'source_trigger' => 'payment_gateway',
            'reference_id' => 'TRX-001',
        ];

        // Missing headers
        $this->postJson('/api/webhooks/token-trigger', $payload)
            ->assertStatus(401)
            ->assertJsonPath('code', 'invalid_signature');

        // Expired timestamp (>5 min)
        $expired = $this->signPayload($payload, now()->subMinutes(10)->timestamp);
        $this->call('POST', '/api/webhooks/token-trigger', [], [], [], $this->transformHeadersToServerVars($expired['headers']), $expired['raw'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'expired_timestamp');

        // Tampered signature
        $valid = $this->signPayload($payload);
        $valid['headers']['X-Webhook-Signature'] = 'sha256=tampered';
        $this->call('POST', '/api/webhooks/token-trigger', [], [], [], $this->transformHeadersToServerVars($valid['headers']), $valid['raw'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'invalid_signature');
    }

    public function test_sync_webhook_creates_token_once_and_is_idempotent_on_replay(): void
    {
        $payload = [
            'source_trigger' => 'payment_gateway',
            'reference_id' => 'TRX-SYNC-100',
            'max_uses' => 5,
            'expires_in_days' => 7,
            'delivery_mode' => 'sync',
        ];

        $signed = $this->signPayload($payload);

        $first = $this->call('POST', '/api/webhooks/token-trigger', [], [], [], $this->transformHeadersToServerVars($signed['headers']), $signed['raw']);
        $first->assertCreated()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('token.max_uses', 5);

        $firstCode = $first->json('token.code');

        // Replay with same reference_id must return exact same token
        $secondSigned = $this->signPayload($payload);
        $second = $this->call('POST', '/api/webhooks/token-trigger', [], [], [], $this->transformHeadersToServerVars($secondSigned['headers']), $secondSigned['raw']);
        $second->assertOk()
            ->assertJsonPath('idempotent_replay', true)
            ->assertJsonPath('token.code', $firstCode);

        $this->assertDatabaseCount('tokens', 1);
    }

    public function test_async_webhook_queues_job_on_webhooks_queue(): void
    {
        Queue::fake();

        $payload = [
            'source_trigger' => 'dcb',
            'reference_id' => 'DCB-ASYNC-200',
            'delivery_mode' => 'async',
        ];

        $signed = $this->signPayload($payload);

        $res = $this->call('POST', '/api/webhooks/token-trigger', [], [], [], $this->transformHeadersToServerVars($signed['headers']), $signed['raw']);
        $res->assertStatus(202)
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('delivery_mode', 'async');

        Queue::assertPushedOn('webhooks', ProcessWebhookTokenJob::class);
    }
}
