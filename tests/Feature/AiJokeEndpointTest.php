<?php

namespace Tests\Feature;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use App\Jobs\RecordTokenLogJob;
use App\Models\SiteSetting;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use App\Services\Token\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiJokeEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function mockProvider(string $class, AiJokeResult $result): void
    {
        $mock = $this->createMock($class);
        $mock->method('name')->willReturn($result->provider);
        $mock->method('generateJoke')->willReturn($result);
        $this->app->instance($class, $mock);
    }

    public function test_token_verify_sets_cookie_and_ai_joke_succeeds_with_quota_deduction(): void
    {
        Queue::fake();

        $token = app(TokenService::class)->generate(maxUses: 3);

        $verify = $this->postJson('/api/token/verify', [
            'token_code' => strtolower($token->code),
        ]);
        $verify->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('token.remaining_uses', 3)
            ->assertCookie(config('aiketawa.token.cookie_name'));

        $this->mockProvider(GeminiProvider::class, new AiJokeResult(
            success: true,
            provider: 'gemini',
            content: 'Kenapa programmer suka kopi? Karena tanpa Java, hidup terasa null.',
            latencyMs: 120,
        ));

        $aiResponse = $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes tentang programmer begadang',
                'category' => 'Kantor',
            ]);

        $aiResponse->assertOk()
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('is_fallback', false)
            ->assertJsonPath('quota.used_count', 1)
            ->assertJsonPath('quota.remaining_uses', 2);

        Queue::assertPushedOn('token_logs', RecordTokenLogJob::class);
    }

    public function test_pre_filter_blocks_leetspeak_without_deducting_quota(): void
    {
        SiteSetting::query()->updateOrCreate(
            ['key' => 'content_blocklist'],
            ['value' => 'kasar, terlarang'],
        );

        $token = app(TokenService::class)->generate(maxUses: 3);

        $response = $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'buatkan jokes tentang k4s4r banget',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'blocked_input');

        $this->assertSame(0, $token->fresh()->used_count);
    }

    public function test_fallback_provider_is_used_when_primary_fails(): void
    {
        Queue::fake();

        $token = app(TokenService::class)->generate(maxUses: 3);

        $this->mockProvider(GeminiProvider::class, new AiJokeResult(
            success: false,
            provider: 'gemini',
            latencyMs: 15000,
            errorCode: 'timeout',
        ));

        $this->mockProvider(OpenAiProvider::class, new AiJokeResult(
            success: true,
            provider: 'openai',
            content: 'Gajian itu cuma numpang lewat di rekening, mirip notif promo.',
            latencyMs: 320,
        ));

        $response = $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => 'jokes soal gajian cepat habis',
            ]);

        $response->assertOk()
            ->assertJsonPath('provider', 'openai')
            ->assertJsonPath('is_fallback', true)
            ->assertJsonPath('quota.remaining_uses', 2);
    }

    public function test_quota_is_refunded_when_both_providers_fail_or_output_blocked(): void
    {
        Queue::fake();

        SiteSetting::query()->updateOrCreate(
            ['key' => 'content_blocklist'],
            ['value' => 'sensitif'],
        );

        $token = app(TokenService::class)->generate(maxUses: 1);

        // Case 1: Both providers fail
        $this->mockProvider(GeminiProvider::class, new AiJokeResult(false, 'gemini', null, 100, 'timeout'));
        $this->mockProvider(OpenAiProvider::class, new AiJokeResult(false, 'openai', null, 100, 'rate_limited'));

        $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', ['prompt' => 'jokes kantor'])
            ->assertStatus(503);

        $this->assertSame(0, $token->fresh()->used_count);

        // Case 2: Output triggers post-filter
        $this->mockProvider(GeminiProvider::class, new AiJokeResult(
            success: true,
            provider: 'gemini',
            content: 'Ini jokes yang mengandung kata sensitif.',
            latencyMs: 90,
        ));

        $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', ['prompt' => 'jokes bebas'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'blocked_output');

        $this->assertSame(0, $token->fresh()->used_count);
    }

    public function test_prompt_exceeding_max_length_is_rejected(): void
    {
        $token = app(TokenService::class)->generate(maxUses: 3);

        $this->withHeader('X-Access-Token', $token->code)
            ->postJson('/api/ai/generate-joke', [
                'prompt' => str_repeat('a', 301),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('prompt');

        $this->assertSame(0, $token->fresh()->used_count);
    }
}
