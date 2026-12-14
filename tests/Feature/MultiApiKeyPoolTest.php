<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Filament\Resources\AiApiKeys\AiApiKeyResource;
use App\Filament\Resources\AiApiKeys\Pages\ManageAiApiKeys;
use App\Models\AiApiKey;
use App\Models\User;
use App\Services\Ai\AiKeyPoolService;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MultiApiKeyPoolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SiteSettingSeeder::class);
    }

    public function test_api_key_is_encrypted_at_rest_masked_and_hidden_from_serialization(): void
    {
        $secret = 'AIzaSySecretTestKey123456789x7K';

        $record = AiApiKey::query()->create([
            'provider' => 'gemini',
            'label' => 'Project Utama',
            'api_key' => $secret,
            'priority' => 1,
            'is_active' => true,
        ]);

        $rawColumn = DB::table('ai_api_keys')->where('id', $record->id)->value('api_key');

        $this->assertNotSame($secret, $rawColumn);
        $this->assertSame('AIza••••9x7K', $record->masked_key);
        $this->assertArrayNotHasKey('api_key', $record->toArray());
    }

    public function test_manager_fails_over_from_rate_limited_db_key_to_second_db_key(): void
    {
        $key1 = AiApiKey::query()->create([
            'provider' => 'gemini',
            'label' => 'Key Satu',
            'api_key' => 'AIzaFirstKey00001111',
            'priority' => 1,
            'is_active' => true,
        ]);

        $key2 = AiApiKey::query()->create([
            'provider' => 'gemini',
            'label' => 'Key Dua',
            'api_key' => 'AIzaSecondKey00002222',
            'priority' => 2,
            'is_active' => true,
        ]);

        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->expects($this->exactly(2))
            ->method('generateJoke')
            ->willReturnCallback(function (string $sys, string $user, array $options): AiJokeResult {
                if (($options['api_key'] ?? '') === 'AIzaFirstKey00001111') {
                    return new AiJokeResult(false, 'gemini', null, 50, 'rate_limited');
                }

                return new AiJokeResult(true, 'gemini', 'Jokes sukses dari key kedua!', 70);
            });
        $this->app->instance(GeminiProvider::class, $mock);

        $result = app(AiProviderManager::class)->generateJoke('jokes kantor');

        $this->assertTrue($result->success);
        $this->assertSame('Jokes sukses dari key kedua!', $result->content);
        $this->assertSame('rate_limited', $key1->fresh()->last_error_code);
        $this->assertNotNull($key1->fresh()->cooldown_until);
        $this->assertSame(1, $key2->fresh()->usage_count);

        // Reset cooldown clears state
        app(AiKeyPoolService::class)->clearCooldown($key1->fresh());
        $this->assertNull($key1->fresh()->cooldown_until);
    }

    public function test_env_multi_key_acts_as_fallback_when_no_active_db_keys_exist(): void
    {
        Config::set('aiketawa.ai.providers.gemini.api_keys', 'AIzaEnvKeyA,AIzaEnvKeyB');
        Config::set('aiketawa.ai.providers.gemini.api_key', '');

        $candidates = app(AiKeyPoolService::class)->getCandidates('gemini');
        $keys = array_column($candidates, 'api_key');

        $this->assertCount(2, $keys);
        $this->assertContains('AIzaEnvKeyA', $keys);
        $this->assertContains('AIzaEnvKeyB', $keys);
    }

    public function test_filament_api_key_page_renders_masked_key_and_never_leaks_plaintext_secret(): void
    {
        $secret = 'AIzaSuperSecretPlaintextNeverLeak9999';

        AiApiKey::query()->create([
            'provider' => 'gemini',
            'label' => 'Billing A',
            'api_key' => $secret,
            'priority' => 1,
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $response = $this->get(AiApiKeyResource::getUrl('index'));
        $response->assertOk();
        $response->assertSee('AIza••••9999');
        $response->assertDontSee($secret);
    }

    public function test_custom_base_url_routes_to_tokenharbor_while_default_routes_to_official_openai(): void
    {
        \App\Models\SiteSetting::query()->updateOrCreate(
            ['key' => 'ai_primary_provider'],
            ['value' => 'openai'],
        );

        AiApiKey::query()->create([
            'provider' => 'openai',
            'label' => 'TokenHarbor',
            'api_key' => 'thk_test_key_1234',
            'base_url' => 'https://api.tokenharbor.ai/v1',
            'model' => 'deepseek-chat',
            'priority' => 1,
            'is_active' => true,
        ]);

        AiApiKey::query()->create([
            'provider' => 'openai',
            'label' => 'OpenAI Resmi',
            'api_key' => 'sk-official-5678',
            'base_url' => null,
            'model' => 'gpt-4o-mini',
            'priority' => 2,
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.tokenharbor.ai/v1/chat/completions' => Http::response(['error' => ['message' => 'Limit reached']], 429),
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Jokes dari OpenAI resmi!']]],
            ], 200),
        ]);

        $result = app(AiProviderManager::class)->generateJoke('jokes kantor');

        $this->assertTrue($result->success);
        $this->assertSame('Jokes dari OpenAI resmi!', $result->content);

        Http::assertSent(fn ($req) => $req->url() === 'https://api.tokenharbor.ai/v1/chat/completions');
        Http::assertSent(fn ($req) => $req->url() === 'https://api.openai.com/v1/chat/completions');
    }

    public function test_import_models_fetches_from_tokenharbor_and_gemini_and_saves_selected_model(): void
    {
        Http::fake([
            'https://tokenharbor.ai/v1/models' => Http::response([
                'data' => [
                    ['id' => 'deepseek-chat'],
                    ['id' => 'claude-3-5-sonnet'],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models' => Http::response([
                'models' => [
                    ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']],
                    ['name' => 'models/embedding-001', 'supportedGenerationMethods' => ['embedContent']],
                ],
            ], 200),
        ]);

        $geminiModels = app(GeminiProvider::class)->listModels('AIzaDummy');
        $this->assertTrue($geminiModels['success']);
        $this->assertSame(['gemini-2.5-flash'], $geminiModels['models']);

        $record = AiApiKey::query()->create([
            'provider' => 'openai',
            'label' => 'TokenHarbor',
            'api_key' => 'thk_test_import_1234',
            'base_url' => 'https://tokenharbor.ai/v1',
            'priority' => 1,
            'is_active' => true,
        ]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        Livewire::test(ManageAiApiKeys::class)
            ->callTableAction('import_models', $record, data: [
                'model' => 'deepseek-chat',
            ])
            ->assertHasNoTableActionErrors();

        $fresh = $record->fresh();
        $this->assertSame(['claude-3-5-sonnet', 'deepseek-chat'], $fresh->available_models);
        $this->assertSame('deepseek-chat', $fresh->model);
    }
}
