<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Models\Category;
use App\Models\SiteSetting;
use App\Models\StaticJoke;
use App\Models\Token;
use App\Models\VasTrigger;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Token\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VasTriggerAndMagicLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('aiketawa.webhook.secret', 'super-secret-vas-key');
        Config::set('aiketawa.webhook.timestamp_tolerance_seconds', 300);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{raw: string, headers: array<string, string>}
     */
    private function signPayload(array $payload, string $secret = 'super-secret-vas-key', ?string $ip = null): array
    {
        $ts = now()->timestamp;
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', "{$ts}.{$raw}", $secret);

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Webhook-Timestamp' => (string) $ts,
            'X-Webhook-Signature' => "sha256={$sig}",
        ];

        $server = $this->transformHeadersToServerVars($headers);
        if ($ip !== null) {
            $server['REMOTE_ADDR'] = $ip;
        }

        return ['raw' => $raw, 'headers' => $server];
    }

    public function test_vas_trigger_reg_and_2day_renewal_links_same_shdc_subscriber_with_optional_revoke_and_content(): void
    {
        $kantor = Category::query()->create(['name' => 'Kantor', 'slug' => 'kantor', 'sort_order' => 1]);

        VasTrigger::query()->create([
            'trigger_code' => 'REG_2D',
            'name' => 'Reg 2 Hari',
            'event_type' => 'reg',
            'action_type' => 'issue_token',
            'source_trigger' => SourceTrigger::Dcb,
            'default_max_uses' => 3,
            'default_expires_in_days' => 2,
            'renewal_policy' => 'issue_new',
            'revoke_previous_on_issue' => false,
            'include_magic_url' => true,
            'is_active' => true,
        ]);

        VasTrigger::query()->create([
            'trigger_code' => 'RENEW_2D',
            'name' => 'Renewal 2 Hari + Konten',
            'event_type' => 'renewal',
            'action_type' => 'token_and_content',
            'source_trigger' => SourceTrigger::Dcb,
            'default_max_uses' => 4,
            'default_expires_in_days' => 2,
            'renewal_policy' => 'issue_new',
            'revoke_previous_on_issue' => true,
            'category_id' => $kantor->id,
            'max_content_chars' => 150,
            'fast_fallback_from_bank' => true,
            'include_magic_url' => true,
            'is_active' => true,
        ]);

        // 1. Initial REG with SHDC token
        $reg = $this->signPayload([
            'trigger_code' => 'REG_2D',
            'reference_id' => 'TRX-REG-001',
            'subscriber_id' => 'SHDC-TNedTGM4LyHJx6tABC',
        ]);

        $regRes = $this->call('POST', '/api/vas/trigger', [], [], [], $reg['headers'], $reg['raw']);
        $regRes->assertCreated()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('subscriber.label', 'SHDC-TNed••••tABC')
            ->assertJsonPath('token.max_uses', 3);

        $firstCode = $regRes->json('token.code');
        $firstToken = Token::query()->where('code', $firstCode)->firstOrFail();
        $this->assertNotNull($firstToken->subscriber_hash);
        $this->assertStringContainsString('?token=' . $firstCode, (string) $regRes->json('token.magic_url'));

        // 2. Renewal 2 days later with SAME SHDC token -> issues new token, revokes old one, and includes joke content
        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->expects($this->once())
            ->method('generateJoke')
            ->willReturn(new AiJokeResult(
                success: true,
                provider: 'gemini',
                content: 'Rapat kantor pagi mirip kuis berhadiah, bedanya yang menang dapat kerjaan baru.',
                latencyMs: 90,
            ));
        $this->app->instance(GeminiProvider::class, $mock);

        $renew = $this->signPayload([
            'trigger_code' => 'RENEW_2D',
            'reference_id' => 'TRX-RENEW-002',
            'shdc_token' => 'SHDC-TNedTGM4LyHJx6tABC',
        ]);

        $renewRes = $this->call('POST', '/api/vas/trigger', [], [], [], $renew['headers'], $renew['raw']);
        $renewRes->assertCreated()
            ->assertJsonPath('event_type', 'renewal')
            ->assertJsonPath('token.max_uses', 4)
            ->assertJsonPath('content.source', 'ai_generated')
            ->assertJsonPath('content.category', 'Kantor');

        $secondCode = $renewRes->json('token.code');
        $this->assertNotSame($firstCode, $secondCode);

        $secondToken = Token::query()->where('code', $secondCode)->firstOrFail();
        $this->assertSame($firstToken->subscriber_hash, $secondToken->subscriber_hash);
        $this->assertSame(TokenStatus::Revoked, $firstToken->fresh()->status);
        $this->assertSame(TokenStatus::Active, $secondToken->status);
    }

    public function test_vas_trigger_extend_existing_policy_refreshes_same_code_and_is_idempotent(): void
    {
        VasTrigger::query()->create([
            'trigger_code' => 'RENEW_EXT',
            'name' => 'Extend Existing',
            'event_type' => 'renewal',
            'action_type' => 'issue_token',
            'source_trigger' => SourceTrigger::Dcb,
            'default_max_uses' => 3,
            'default_expires_in_days' => 2,
            'renewal_policy' => 'extend_existing',
            'is_active' => true,
        ]);

        // Seed existing token via REG with 2 used quota
        $sub = 'SHDC-ExtendUser9988';
        $regSigned = $this->signPayload([
            'trigger_code' => 'RENEW_EXT',
            'reference_id' => 'TRX-INIT-1',
            'subscriber_id' => $sub,
        ]);
        $init = $this->call('POST', '/api/vas/trigger', [], [], [], $regSigned['headers'], $regSigned['raw'])->assertCreated();
        $code = $init->json('token.code');

        Token::query()->where('code', $code)->update(['used_count' => 3, 'status' => TokenStatus::Exhausted->value]);

        // Renewal arrives 2 days later -> extends same token and resets quota to 0/5
        $extSigned = $this->signPayload([
            'trigger_code' => 'RENEW_EXT',
            'reference_id' => 'TRX-EXT-2',
            'subscriber_id' => $sub,
            'max_uses' => 5,
        ]);
        $extRes = $this->call('POST', '/api/vas/trigger', [], [], [], $extSigned['headers'], $extSigned['raw']);
        $extRes->assertOk()
            ->assertJsonPath('idempotent_replay', false)
            ->assertJsonPath('token.code', $code)
            ->assertJsonPath('token.extended_existing', true)
            ->assertJsonPath('token.max_uses', 5)
            ->assertJsonPath('token.remaining_uses', 5);

        // Replay of TRX-EXT-2 must return idempotent_replay=true without creating another row
        $replay = $this->signPayload([
            'trigger_code' => 'RENEW_EXT',
            'reference_id' => 'TRX-EXT-2',
            'subscriber_id' => $sub,
            'max_uses' => 5,
        ]);
        $this->call('POST', '/api/vas/trigger', [], [], [], $replay['headers'], $replay['raw'])
            ->assertOk()
            ->assertJsonPath('idempotent_replay', true)
            ->assertJsonPath('token.code', $code);

        $this->assertDatabaseCount('tokens', 1);
    }

    public function test_vas_trigger_unreg_revokes_only_target_subscriber_and_content_uses_bank_fallback(): void
    {
        $receh = Category::query()->create(['name' => 'Receh', 'slug' => 'receh', 'sort_order' => 1]);
        StaticJoke::query()->create([
            'category_id' => $receh->id,
            'slug' => 'bank-receh-1',
            'content' => 'Kalender selalu tenang karena punya banyak tanggal.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subHour(),
        ]);

        VasTrigger::query()->create([
            'trigger_code' => 'REG_BASIC',
            'name' => 'Reg Basic',
            'event_type' => 'reg',
            'action_type' => 'issue_token',
            'source_trigger' => SourceTrigger::Dcb,
            'default_expires_in_days' => 2,
            'is_active' => true,
        ]);

        VasTrigger::query()->create([
            'trigger_code' => 'UNREG_BASIC',
            'name' => 'Unreg',
            'event_type' => 'unreg',
            'action_type' => 'issue_token',
            'source_trigger' => SourceTrigger::Dcb,
            'is_active' => true,
        ]);

        VasTrigger::query()->create([
            'trigger_code' => 'SMS_CONTENT',
            'name' => 'SMS Joke Push',
            'event_type' => 'content_only',
            'action_type' => 'generate_content',
            'source_trigger' => SourceTrigger::Dcb,
            'category_id' => $receh->id,
            'max_content_chars' => 140,
            'fast_fallback_from_bank' => true,
            'is_active' => true,
        ]);

        $targetShdc = 'SHDC-TargetUser12345';
        $otherShdc = 'SHDC-OtherUser67890';

        $p1 = $this->signPayload(['trigger_code' => 'REG_BASIC', 'reference_id' => 'R1', 'subscriber_id' => $targetShdc]);
        $p2 = $this->signPayload(['trigger_code' => 'REG_BASIC', 'reference_id' => 'R2', 'subscriber_id' => $otherShdc]);
        $c1 = $this->call('POST', '/api/vas/trigger', [], [], [], $p1['headers'], $p1['raw'])->json('token.code');
        $c2 = $this->call('POST', '/api/vas/trigger', [], [], [], $p2['headers'], $p2['raw'])->json('token.code');

        // Trigger UNREG for target subscriber
        $unreg = $this->signPayload(['trigger_code' => 'UNREG_BASIC', 'reference_id' => 'U1', 'subscriber_id' => $targetShdc]);
        $this->call('POST', '/api/vas/trigger', [], [], [], $unreg['headers'], $unreg['raw'])
            ->assertOk()
            ->assertJsonPath('event_type', 'unreg')
            ->assertJsonPath('revoked_count', 1);

        $this->assertSame(TokenStatus::Revoked, Token::query()->where('code', $c1)->firstOrFail()->status);
        $this->assertSame(TokenStatus::Active, Token::query()->where('code', $c2)->firstOrFail()->status);

        // Content-only trigger falls back cleanly to static bank when AI fails
        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->method('generateJoke')->willReturn(new AiJokeResult(false, 'gemini', null, 50, 'timeout'));
        $this->app->instance(GeminiProvider::class, $mock);

        $contentReq = $this->signPayload(['trigger_code' => 'SMS_CONTENT', 'reference_id' => 'C1', 'subscriber_id' => $otherShdc]);
        $contentRes = $this->call('POST', '/api/vas/trigger', [], [], [], $contentReq['headers'], $contentReq['raw']);
        $contentRes->assertOk()
            ->assertJsonPath('content.source', 'static_bank')
            ->assertJsonPath('content.text', 'Kalender selalu tenang karena punya banyak tanggal.');
    }

    public function test_magic_link_auto_login_respects_cms_toggle_and_works_when_full_token_gated(): void
    {
        SiteSetting::query()->updateOrCreate(['key' => 'global_access_mode'], ['value' => 'full_token_gated']);
        SiteSetting::query()->updateOrCreate(['key' => 'vas_magic_link_auto_login_enabled'], ['value' => '1']);

        $token = app(TokenService::class)->generate(maxUses: 3);

        // Magic link auto-verifies token, strips ?token= via 302 redirect, and attaches HttpOnly cookie
        $res = $this->get('/?token=' . $token->code);
        $res->assertRedirect('/')
            ->assertCookie(config('aiketawa.token.cookie_name'));

        // Token quota must remain untouched (0 used)
        $this->assertSame(0, $token->fresh()->used_count);

        // When disabled in CMS, ?token= does NOT bypass token gate
        SiteSetting::query()->updateOrCreate(['key' => 'vas_magic_link_auto_login_enabled'], ['value' => '0']);
        $this->get('/?token=' . $token->code)
            ->assertRedirect(route('token.gate'));
    }

    public function test_cms_encrypted_webhook_secret_and_ip_allowlist_enforce_access(): void
    {
        SiteSetting::query()->updateOrCreate(
            ['key' => 'vas_webhook_secret'],
            ['value' => Crypt::encryptString('cms-encrypted-secret-999')],
        );
        SiteSetting::query()->updateOrCreate(
            ['key' => 'vas_allowed_ips'],
            ['value' => '10.20.30.40'],
        );

        VasTrigger::query()->create([
            'trigger_code' => 'PING_REG',
            'name' => 'Ping',
            'event_type' => 'reg',
            'action_type' => 'issue_token',
            'source_trigger' => SourceTrigger::Dcb,
            'is_active' => true,
        ]);

        $payload = ['trigger_code' => 'PING_REG', 'reference_id' => 'IP-CHECK-1', 'subscriber_id' => 'SHDC-111122223333'];

        // Non-allowlisted IP rejected
        $denied = $this->signPayload($payload, 'cms-encrypted-secret-999', '203.0.113.55');
        $this->call('POST', '/api/vas/trigger', [], [], [], $denied['headers'], $denied['raw'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'ip_not_allowed');

        // Allowlisted IP + CMS secret succeeds
        $allowed = $this->signPayload($payload, 'cms-encrypted-secret-999', '10.20.30.40');
        $this->call('POST', '/api/vas/trigger', [], [], [], $allowed['headers'], $allowed['raw'])
            ->assertCreated()
            ->assertJsonPath('token.vas_trigger_code', 'PING_REG');
    }

    public function test_inbound_vas_ping_and_dry_run_verify_connection_without_persisting_tokens(): void
    {
        $receh = Category::query()->create(['name' => 'Receh', 'slug' => 'receh', 'sort_order' => 1]);
        StaticJoke::query()->create([
            'category_id' => $receh->id,
            'slug' => 'preview-joke',
            'content' => 'Contoh joke bank untuk dry-run preview.',
            'access_level' => AccessLevel::Public,
            'published_at' => now()->subMinute(),
        ]);

        $trigger = VasTrigger::query()->create([
            'trigger_code' => 'RENEW_TEST',
            'name' => 'Test Trigger',
            'event_type' => 'renewal',
            'action_type' => 'token_and_content',
            'source_trigger' => SourceTrigger::Dcb,
            'default_max_uses' => 3,
            'default_expires_in_days' => 2,
            'category_id' => $receh->id,
            'is_active' => true,
        ]);

        // Unauthenticated ping rejected
        $this->postJson('/api/vas/ping', ['trigger_code' => 'RENEW_TEST'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'invalid_signature');

        // Signed ping verifies DB, Redis, HMAC, and trigger_code cleanly
        $ping = $this->signPayload(['trigger_code' => 'RENEW_TEST']);
        $this->call('POST', '/api/vas/ping', [], [], [], $ping['headers'], $ping['raw'])
            ->assertOk()
            ->assertJsonPath('status', 'connected')
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('services.postgres', 'ok')
            ->assertJsonPath('services.redis', 'ok')
            ->assertJsonPath('active_triggers_count', 1)
            ->assertJsonPath('trigger_check.exists', true)
            ->assertJsonPath('trigger_check.is_active', true);

        // Dry-run trigger simulates token + content without creating rows or incrementing hit_count
        $dryRun = $this->signPayload([
            'trigger_code' => 'RENEW_TEST',
            'reference_id' => 'DRY-TRX-1',
            'subscriber_id' => 'SHDC-DryRunSubscriber99',
            'dry_run' => true,
        ]);

        $this->call('POST', '/api/vas/trigger', [], [], [], $dryRun['headers'], $dryRun['raw'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('content.source', 'dry_run_preview')
            ->assertJsonPath('token.dry_run', true);

        $this->assertDatabaseCount('tokens', 0);
        $this->assertSame(0, $trigger->fresh()->hit_count);
    }

    public function test_outbound_vas_callback_sends_signed_ping_and_blocks_ssrf_targets(): void
    {
        Http::fake([
            'https://vas-dashboard.example.test/callback' => Http::response(['received' => true], 200),
        ]);

        $service = app(\App\Services\Vas\VasCallbackService::class);

        // Reject private / localhost SSRF targets before dispatching HTTP
        $ssrfBlocked = $service->sendTestPing('https://127.0.0.1/callback');
        $this->assertFalse($ssrfBlocked['success']);
        Http::assertNothingSent();

        // Valid external HTTPS target receives signed HMAC headers
        $ok = $service->sendTestPing('https://vas-dashboard.example.test/callback');
        $this->assertTrue($ok['success']);
        $this->assertSame(200, $ok['status_code']);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            return $request->url() === 'https://vas-dashboard.example.test/callback'
                && $request->header('X-AiKetawa-Event')[0] === 'vas.ping'
                && str_starts_with($request->header('X-Webhook-Signature')[0] ?? '', 'sha256=');
        });
    }
}
