<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Models\TokenLog;
use App\Notifications\SystemHealthAlertNotification;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use App\Services\Token\TokenService;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class HardeningAndMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteSettingSeeder::class);
    }

    public function test_dynamic_html_pages_include_no_store_cache_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    public function test_ai_outage_sends_throttled_admin_alert_notification(): void
    {
        Notification::fake();
        Config::set('aiketawa.alerting.email', 'ops@aiketawa.local');

        $gemini = $this->createMock(GeminiProvider::class);
        $gemini->method('name')->willReturn('gemini');
        $gemini->method('generateJoke')->willReturn(new AiJokeResult(false, 'gemini', null, 100, 'timeout'));
        $this->app->instance(GeminiProvider::class, $gemini);

        $openai = $this->createMock(OpenAiProvider::class);
        $openai->method('name')->willReturn('openai');
        $openai->method('generateJoke')->willReturn(new AiJokeResult(false, 'openai', null, 100, 'rate_limited'));
        $this->app->instance(OpenAiProvider::class, $openai);

        $manager = app(AiProviderManager::class);
        $manager->generateJoke('jokes kantor');
        $manager->generateJoke('jokes kantor kedua');

        // Throttled: only 1 notification sent despite 2 consecutive failures
        Notification::assertSentTimes(SystemHealthAlertNotification::class, 1);
    }

    public function test_anonymize_ips_and_mass_prunable_cleanup_work_on_token_logs(): void
    {
        $token = app(TokenService::class)->generate(maxUses: 3);

        $recent = TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'recent',
            'ip_address' => '203.0.113.45',
            'ai_provider' => 'gemini',
            'is_fallback' => false,
            'ai_status' => 'success',
            'response_time_ms' => 100,
            'created_at' => now()->subDay(),
        ]);

        $midOld = TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'mid-old',
            'ip_address' => '203.0.113.88',
            'ai_provider' => 'gemini',
            'is_fallback' => false,
            'ai_status' => 'success',
            'response_time_ms' => 100,
            'created_at' => now()->subDays(20),
        ]);

        $veryOld = TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'very-old',
            'ip_address' => '198.51.100.77',
            'ai_provider' => 'openai',
            'is_fallback' => true,
            'ai_status' => 'failed',
            'error_code' => 'timeout',
            'response_time_ms' => 15000,
            'created_at' => now()->subDays(95),
        ]);

        $this->artisan('logs:anonymize-ips')->assertSuccessful();

        $this->assertSame('203.0.113.45', $recent->fresh()->ip_address);
        $this->assertSame('203.0.113.0', $midOld->fresh()->ip_address);

        $this->artisan('model:prune', ['--model' => TokenLog::class, '--chunk' => 100])->assertSuccessful();

        $this->assertDatabaseHas('token_logs', ['id' => $recent->id]);
        $this->assertDatabaseHas('token_logs', ['id' => $midOld->id]);
        $this->assertDatabaseMissing('token_logs', ['id' => $veryOld->id]);
    }
}
