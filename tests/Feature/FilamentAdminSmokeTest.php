<?php

namespace Tests\Feature;

use App\DTOs\AiJokeResult;
use App\Enums\AccessLevel;
use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Filament\Pages\Auth\AdminLogin;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\HomepageSettingsPage;
use App\Filament\Pages\SiteAndAiSettingsPage;
use App\Filament\Resources\AiApiKeys\AiApiKeyResource;
use App\Filament\Resources\AiApiKeys\Pages\ManageAiApiKeys;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\StaticJokes\Pages\ListStaticJokes;
use App\Filament\Resources\StaticJokes\StaticJokeResource;
use App\Models\AiApiKey;
use App\Notifications\SystemHealthAlertNotification;
use App\Services\Ai\Providers\GeminiProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use App\Filament\Resources\TokenLogs\Pages\ListTokenLogs;
use App\Filament\Resources\TokenLogs\TokenLogResource;
use App\Filament\Resources\Tokens\Pages\ManageTokens;
use App\Filament\Resources\Tokens\TokenResource;
use App\Filament\Resources\VasTriggers\Pages\ManageVasTriggers;
use App\Filament\Resources\VasTriggers\VasTriggerResource;
use App\Filament\Widgets\AiProviderPerformanceChart;
use App\Filament\Widgets\DailyActivityChart;
use App\Filament\Widgets\HourlyTrafficChart;
use App\Filament\Widgets\TokenSummaryChart;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Models\Token;
use App\Models\TokenLog;
use App\Models\User;
use App\Services\Token\TokenService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentAdminSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_page_renders_adaptive_brand_logo_and_security_footer(): void
    {
        $adminPath = config('aiketawa.admin_path');

        $this->get("/{$adminPath}/login")
            ->assertOk()
            ->assertSee('AI Ketawa CMS')
            ->assertSee('aiketawa-brand-title')
            ->assertSee('Panel Operasional')
            ->assertSee('Dilindungi Autentikasi MFA');
    }

    public function test_authenticated_admin_with_mfa_can_render_all_filament_pages(): void
    {
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);

        $this->actingAs($admin);

        $adminPath = config('aiketawa.admin_path');

        $this->get("/{$adminPath}")
            ->assertOk()
            ->assertSee('Selamat datang,')
            ->assertSee('TOKEN TERBIT PER JAM')
            ->assertSee('PEMAKAIAN AI HARIAN')
            ->assertSee('STATUS & KUOTA TOKEN')
            ->assertSee('PERFORMA AI & MOOD POPULER')
            ->assertDontSee('Total Token Diterbitkan')
            ->assertDontSee('Manajemen Token Terbaru')
            ->assertDontSee('Log Aktivitas AI Terbaru');

        $this->get(TokenResource::getUrl('index'))->assertOk();
        $this->get(TokenLogResource::getUrl('index'))->assertOk();
        $this->get(CategoryResource::getUrl('index'))
            ->assertOk()
            ->assertSee(CategoryResource::getUrl('create'), false);
        $this->get(CategoryResource::getUrl('create'))->assertOk();
        $this->get(StaticJokeResource::getUrl('index'))
            ->assertOk()
            ->assertSee(StaticJokeResource::getUrl('create'), false);
        $this->get(StaticJokeResource::getUrl('create'))->assertOk();
        $this->get(HomepageSettingsPage::getUrl())->assertOk()->assertSee('Pratinjau Hero');
        $this->get(SiteAndAiSettingsPage::getUrl())->assertOk();
        $this->get(AiApiKeyResource::getUrl('index'))->assertOk();
        $this->get(VasTriggerResource::getUrl('index'))->assertOk();
    }

    public function test_custom_dashboard_livewire_can_generate_manual_token(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);

        $this->actingAs($admin);

        Livewire::test(Dashboard::class)
            ->call('openGenerateModal')
            ->assertSet('showGenerateModal', true)
            ->set('newSourceTrigger', 'promo')
            ->set('newMaxUses', 5)
            ->call('createManualToken')
            ->assertSet('showGenerateModal', false)
            ->assertDispatched('dashboard-tokens-updated');

        $token = Token::query()->firstOrFail();
        $this->assertSame(5, $token->max_uses);
    }

    public function test_manage_tokens_sheet_supports_inline_filters_matrix_mode_export_csv_and_bulk_revoke(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $tokenService = app(TokenService::class);
        $tokenA = $tokenService->generate(maxUses: 3, sourceTrigger: SourceTrigger::Manual);
        $tokenB = $tokenService->generate(maxUses: 5, sourceTrigger: SourceTrigger::Promo);

        Livewire::test(ManageTokens::class)
            ->assertSee('Operations & Token Ledger')
            ->assertSee('2 row(s) found')
            ->assertCanSeeTableRecords([$tokenA, $tokenB])
            ->set('filterSource', SourceTrigger::Promo->value)
            ->call('applyListFilters')
            ->assertSee('1 row(s) found')
            ->assertCanSeeTableRecords([$tokenB])
            ->assertCanNotSeeTableRecords([$tokenA])
            ->call('resetListFilters')
            ->assertSee('2 row(s) found')
            ->call('setViewMode', 'matrix')
            ->assertSet('viewMode', 'matrix')
            ->assertSee('RINGKASAN PLATFORM (SEMUA SUMBER)')
            ->assertSee('REDEMPTION %')
            ->call('setMatrixGranularity', 'hourly')
            ->assertSet('matrixGranularity', 'hourly')
            ->call('setMatrixGranularity', 'monthly')
            ->assertSet('matrixGranularity', 'monthly')
            ->call('setViewMode', 'list')
            ->callAction('export_csv')
            ->assertFileDownloaded();

        Livewire::test(ManageTokens::class)
            ->callTableBulkAction('bulk_revoke', [$tokenA->id, $tokenB->id]);

        $this->assertSame(TokenStatus::Revoked, $tokenA->fresh()->status);
        $this->assertSame(TokenStatus::Revoked, $tokenB->fresh()->status);
    }

    public function test_dashboard_chart_widgets_render_and_filter_cleanly(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $token = app(TokenService::class)->generate(maxUses: 3);

        TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'Jokes bapak-bapak tanggal tua',
            'category' => 'Lucu',
            'ip_address' => '127.0.0.1',
            'ai_provider' => 'openai',
            'is_fallback' => false,
            'ai_status' => 'success',
            'response_time_ms' => 412,
        ]);

        Livewire::test(HourlyTrafficChart::class)
            ->assertSee('TOKEN TERBIT PER JAM')
            ->assertSee('3 Hari Terakhir')
            ->assertSee('Hari ini: 1 Token (+3 Kuota)');

        Livewire::test(DailyActivityChart::class)
            ->assertSee('PEMAKAIAN AI HARIAN')
            ->assertSee('30 Hari Terakhir')
            ->assertSee('Total: 1 Sukses')
            ->set('filter', 'month')
            ->assertSet('filter', 'month')
            ->assertSee('Bulan Ini')
            ->set('filter', '30')
            ->assertSet('filter', '30');

        Livewire::test(TokenSummaryChart::class)
            ->assertSee('STATUS & KUOTA TOKEN')
            ->assertSee('Total 1 token (+1 bln ini)')
            ->assertSee('Redemption 0,0%')
            ->assertSee('Sisa 3 kuota')
            ->set('filter', 'source')
            ->assertSet('filter', 'source')
            ->assertSee('Manual Admin');

        Livewire::test(AiProviderPerformanceChart::class)
            ->assertSee('PERFORMA AI & MOOD POPULER')
            ->assertSee('Success 100,0%')
            ->assertSee('Avg 412 ms')
            ->set('filter', 'today')
            ->assertSet('filter', 'today')
            ->assertSee('Hari Ini')
            ->set('filter', 'mood')
            ->assertSet('filter', 'mood')
            ->assertSee('Top 5 Mood (30 Hari Terakhir)')
            ->assertSee('Lucu');
    }

    public function test_homepage_settings_page_saves_opacity_and_updates_public_hero(): void
    {
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        Livewire::test(HomepageSettingsPage::class)
            ->set('data.hero_image_opacity', 55)
            ->set('data.hero_overlay_opacity', 60)
            ->set('data.hero_title', 'Promo Spesial Ketawa Bareng AI!')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->get('/')
            ->assertOk()
            ->assertSee('Promo Spesial Ketawa Bareng AI!')
            ->assertSee('opacity: 0.55;', false)
            ->assertSee('rgba(0, 35, 111, 0.60)', false);
    }

    public function test_site_settings_updates_dynamic_default_token_quota_and_bulk_top_up(): void
    {
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        Livewire::test(SiteAndAiSettingsPage::class)
            ->set('data.token_default_max_uses', 10)
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(Dashboard::class)
            ->call('openGenerateModal')
            ->assertSet('newMaxUses', 10)
            ->call('createManualToken');

        $token = Token::query()->latest('id')->firstOrFail();
        $this->assertSame(10, $token->max_uses);

        Livewire::test(ManageTokens::class)
            ->callTableBulkAction('bulk_top_up', [$token->id], data: [
                'additional_uses' => 5,
                'note' => 'Bonus campaign',
            ]);

        $this->assertSame(15, $token->fresh()->max_uses);
    }

    public function test_token_logs_spreadsheet_supports_inline_filters_summary_and_csv_export(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $token = app(TokenService::class)->generate(maxUses: 3);

        $logPrimary = TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'Jokes tentang kopi pagi',
            'category' => 'Receh',
            'ip_address' => '127.0.0.1',
            'ai_provider' => 'gemini',
            'is_fallback' => false,
            'ai_status' => 'success',
            'response_time_ms' => 450,
        ]);

        $logFallback = TokenLog::query()->create([
            'token_id' => $token->id,
            'prompt_topic' => 'Jokes meeting senin',
            'category' => 'Kantor',
            'ip_address' => '127.0.0.1',
            'ai_provider' => 'openai',
            'is_fallback' => true,
            'ai_status' => 'failed',
            'error_code' => 'http_401',
            'response_time_ms' => 950,
        ]);

        Livewire::test(ListTokenLogs::class)
            ->assertSee('AI Request &amp; Routing Ledger', false)
            ->assertSee('2 row(s) found')
            ->assertSee('Success 50,0%')
            ->assertSee('Avg 700 ms')
            ->assertSee('Fallback 1')
            ->assertCanSeeTableRecords([$logPrimary, $logFallback])
            ->set('filterRouting', 'fallback')
            ->call('applyListFilters')
            ->assertSee('1 row(s) found')
            ->assertCanSeeTableRecords([$logFallback])
            ->assertCanNotSeeTableRecords([$logPrimary])
            ->call('resetListFilters')
            ->assertSee('2 row(s) found')
            ->callAction('export_csv')
            ->assertFileDownloaded();
    }

    public function test_categories_spreadsheet_supports_filters_reorder_cache_invalidation_and_export(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $catEmpty = Category::query()->create([
            'name' => 'Receh',
            'slug' => 'receh',
            'sort_order' => 1,
        ]);
        $catFilled = Category::query()->create([
            'name' => 'Kantor',
            'slug' => 'kantor',
            'sort_order' => 2,
        ]);

        StaticJoke::query()->create([
            'category_id' => $catFilled->id,
            'content' => 'Lembur terus sampai laptop ikutan ngantuk.',
            'slug' => 'lembur-laptop-ngantuk',
            'is_public' => true,
        ]);

        Livewire::test(ListCategories::class)
            ->assertSee('Category &amp; Mood Taxonomy', false)
            ->assertSee('aiketawa-categories-sheet')
            ->assertSee('2 row(s) found')
            ->assertSee('Terisi 1/2')
            ->assertSee('Total 1 jokes')
            ->assertCanSeeTableRecords([$catEmpty, $catFilled])
            ->set('filterJokeStatus', 'empty')
            ->call('applyListFilters')
            ->assertSee('1 row(s) found')
            ->assertCanSeeTableRecords([$catEmpty])
            ->assertCanNotSeeTableRecords([$catFilled])
            ->call('resetListFilters')
            ->assertSee('2 row(s) found')
            ->assertSee('Urutkan Data')
            ->assertSeeHtml('hidden="hidden"')
            ->call('toggleTableReordering')
            ->assertSet('isTableReordering', true)
            ->assertSee('Selesai Urutkan')
            ->call('toggleTableReordering')
            ->assertSet('isTableReordering', false)
            ->call('reorderTable', [(string) $catFilled->id, (string) $catEmpty->id])
            ->callAction('export_csv')
            ->assertFileDownloaded();

        $this->assertSame(1, $catFilled->fresh()->sort_order);
        $this->assertSame(2, $catEmpty->fresh()->sort_order);
    }

    public function test_static_jokes_spreadsheet_supports_filters_draft_publish_and_auto_generate_action(): void
    {
        $this->seed([SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $category = Category::query()->create([
            'name' => 'Receh',
            'slug' => 'receh',
            'sort_order' => 1,
        ]);

        $draftJoke = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'draft-joke-ai',
            'content' => 'Kenapa laptop selalu dingin? Karena banyak windows yang kebuka.',
            'access_level' => AccessLevel::Public,
            'source_type' => 'ai_auto',
            'ai_provider' => 'gemini',
            'published_at' => null,
        ]);

        $manualJoke = StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'manual-joke-tayang',
            'content' => 'Dompet tanggal tua lebih tipis daripada sinyal di lift.',
            'access_level' => AccessLevel::Public,
            'source_type' => 'manual',
            'published_at' => now()->subDay(),
        ]);

        Livewire::test(ListStaticJokes::class)
            ->assertSee('Daily Humor Bank &amp; Moderation', false)
            ->assertSee('2 row(s) found')
            ->assertSee('Tayang 1')
            ->assertSee('Draft 1')
            ->assertSee('AI Auto 1')
            ->assertCanSeeTableRecords([$draftJoke, $manualJoke])
            ->set('filterPublishState', 'draft')
            ->call('applyListFilters')
            ->assertSee('1 row(s) found')
            ->assertCanSeeTableRecords([$draftJoke])
            ->assertCanNotSeeTableRecords([$manualJoke])
            ->call('resetListFilters')
            ->callTableAction('toggle_publish', $draftJoke)
            ->callTableAction('toggle_featured', $manualJoke)
            ->callAction('export_csv')
            ->assertFileDownloaded();

        $this->assertNotNull($draftJoke->fresh()->published_at);
        $this->assertTrue($manualJoke->fresh()->is_daily_featured);

        // Create second empty category and test header action generate_daily_now
        $kantorCategory = Category::query()->create([
            'name' => 'Kantor',
            'slug' => 'kantor',
            'sort_order' => 2,
        ]);

        $mock = $this->createMock(GeminiProvider::class);
        $mock->method('name')->willReturn('gemini');
        $mock->expects($this->once())
            ->method('generateJoke')
            ->willReturn(new AiJokeResult(
                success: true,
                provider: 'gemini',
                content: 'Kopi pagi di kantor adalah alasan kenapa rapat jam sembilan masih selamat.',
                latencyMs: 90,
            ));
        $this->app->instance(GeminiProvider::class, $mock);

        Livewire::test(ListStaticJokes::class)
            ->callAction('generate_daily_now');

        $this->assertDatabaseHas('static_jokes', [
            'category_id' => $kantorCategory->id,
            'source_type' => 'ai_auto',
            'content' => 'Kopi pagi di kantor adalah alasan kenapa rapat jam sembilan masih selamat.',
        ]);
    }

    public function test_site_and_ai_settings_saves_dynamic_daily_joke_modes(): void
    {
        $this->seed([SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        Livewire::test(SiteAndAiSettingsPage::class)
            ->set('data.auto_daily_jokes_enabled', '1')
            ->set('data.auto_daily_jokes_publish_mode', 'draft_review')
            ->set('data.auto_daily_jokes_featured_mode', 'none')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('site_settings', [
            'key' => 'auto_daily_jokes_publish_mode',
            'value' => 'draft_review',
        ]);
        $this->assertDatabaseHas('site_settings', [
            'key' => 'auto_daily_jokes_featured_mode',
            'value' => 'none',
        ]);
    }

    public function test_ai_api_keys_spreadsheet_supports_filters_toggle_test_reset_create_modal_and_safe_export(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        $geminiCooldown = AiApiKey::query()->create([
            'provider' => 'gemini',
            'label' => 'Gemini Utama',
            'api_key' => 'AIza_secret_test_key_do_not_export_1234',
            'model' => 'gemini-2.5-flash',
            'priority' => 1,
            'is_active' => true,
            'usage_count' => 14,
            'last_error_code' => 'rate_limited',
            'cooldown_until' => now()->addMinutes(5),
        ]);

        $openaiHealthy = AiApiKey::query()->create([
            'provider' => 'openai',
            'label' => 'TokenHarbor Backup',
            'api_key' => 'sk_secret_openai_test_5678',
            'base_url' => 'https://tokenharbor.ai/v1',
            'model' => 'gpt-4o-mini',
            'priority' => 2,
            'is_active' => false,
            'usage_count' => 6,
        ]);

        $mockGemini = $this->createMock(GeminiProvider::class);
        $mockGemini->method('name')->willReturn('gemini');
        $mockGemini->expects($this->once())
            ->method('generateJoke')
            ->willReturn(new AiJokeResult(
                success: true,
                provider: 'gemini',
                content: 'OK',
                latencyMs: 95,
            ));
        $this->app->instance(GeminiProvider::class, $mockGemini);

        $livewire = Livewire::test(ManageAiApiKeys::class)
            ->assertSee('Key Pool, Failover &amp; Model Registry', false)
            ->assertSee('2 row(s) found')
            ->assertSee('Aktif 1')
            ->assertSee('Cooldown 1')
            ->assertSee('Total Hit 20')
            ->assertCanSeeTableRecords([$geminiCooldown, $openaiHealthy])
            ->set('filterStatus', 'cooldown')
            ->call('applyListFilters')
            ->assertSee('1 row(s) found')
            ->assertCanSeeTableRecords([$geminiCooldown])
            ->assertCanNotSeeTableRecords([$openaiHealthy])
            ->call('resetListFilters')
            ->assertSee('2 row(s) found')
            ->callTableAction('toggle_active', $openaiHealthy)
            ->callTableAction('test_connection', $geminiCooldown)
            ->callAction('create', data: [
                'provider' => 'openai',
                'label' => 'OpenAI Baru Modal',
                'api_key' => 'sk-new-modal-key-9999',
                'priority' => 3,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $this->assertTrue($openaiHealthy->fresh()->is_active);
        $this->assertNull($geminiCooldown->fresh()->cooldown_until);
        $this->assertNull($geminiCooldown->fresh()->last_error_code);
        $this->assertDatabaseHas('ai_api_keys', [
            'label' => 'OpenAI Baru Modal',
            'masked_key' => 'sk-n••••9999',
        ]);

        $exportResponse = $livewire->callAction('export_csv');
        $exportResponse->assertFileDownloaded();
    }

    public function test_admin_login_enforces_distributed_email_lockout_and_triggers_security_alert(): void
    {
        Cache::flush();
        Notification::fake();
        config(['aiketawa.alerting.email' => 'security@aiketawa.local']);

        $admin = User::factory()->create([
            'email' => 'ops-guard@aiketawa.local',
            'password' => 'SuperSecretPassword!2026',
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);

        // Layer 1: Same-IP burst allows 5 attempts, then Filament's 60s IP rate limiter blocks the 6th attempt
        foreach (range(1, 5) as $idx) {
            Livewire::test(AdminLogin::class)
                ->set('data.email', $admin->email)
                ->set('data.password', 'wrong-password-' . $idx)
                ->call('authenticate')
                ->assertHasErrors(['data.email']);
        }

        Livewire::test(AdminLogin::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'wrong-password-6')
            ->call('authenticate')
            ->assertHasNoErrors();

        // Layer 2: Simulate attempts 6..10 coming from different IPs by clearing only the short per-IP key
        $shortIpKey = 'livewire-rate-limiter:' . sha1(AdminLogin::class . '|authenticate|127.0.0.1');
        foreach (range(6, 10) as $idx) {
            RateLimiter::clear($shortIpKey);
            Livewire::test(AdminLogin::class)
                ->set('data.email', $admin->email)
                ->set('data.password', 'wrong-password-' . $idx)
                ->call('authenticate')
                ->assertHasErrors(['data.email']);
        }

        // Security alert dispatched once brute-force threshold reached
        Notification::assertSentOnDemand(SystemHealthAlertNotification::class);

        // 11th attempt even with CORRECT password from a fresh IP is blocked by 15-min email lockout
        RateLimiter::clear($shortIpKey);
        Livewire::test(AdminLogin::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'SuperSecretPassword!2026')
            ->call('authenticate')
            ->assertNotified('Terlalu banyak percobaan login gagal');

        $this->assertGuest();
    }

    public function test_vas_triggers_cms_resource_creates_rules_simulates_trigger_and_token_search_matches_shdc(): void
    {
        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);
        $this->actingAs($admin);

        Livewire::test(ManageVasTriggers::class)
            ->assertSee('Telco Billing, 2-Day Renewal &amp; Content API Rules', false)
            ->callAction('create', data: [
                'trigger_code' => 'renew_2d',
                'name' => 'Renewal Harian 2D',
                'event_type' => 'renewal',
                'action_type' => 'issue_token',
                'source_trigger' => SourceTrigger::Dcb->value,
                'default_max_uses' => 3,
                'default_expires_in_days' => 2,
                'renewal_policy' => 'issue_new',
                'revoke_previous_on_issue' => false,
                'include_magic_url' => true,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $trigger = \App\Models\VasTrigger::query()->where('trigger_code', 'RENEW_2D')->firstOrFail();

        // Dry-run simulation in CMS does not insert tokens or increment hit_count
        Livewire::test(ManageVasTriggers::class)
            ->callTableAction('test_trigger', $trigger, data: [
                'subscriber_id' => 'SHDC-DryRunCheck1111',
                'reference_id' => 'SIM-DRY-001',
                'dry_run' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseMissing('tokens', ['reference_id' => 'SIM-DRY-001']);
        $this->assertSame(0, $trigger->fresh()->hit_count);

        // Non-dry-run simulation creates mapped token
        Livewire::test(ManageVasTriggers::class)
            ->callTableAction('test_trigger', $trigger, data: [
                'subscriber_id' => 'SHDC-TestSearch9988',
                'reference_id' => 'SIM-TEST-001',
                'dry_run' => false,
            ])
            ->assertHasNoTableActionErrors();

        $createdToken = Token::query()->where('reference_id', 'SIM-TEST-001')->firstOrFail();
        $this->assertSame('RENEW_2D', $createdToken->vas_trigger_code);
        $this->assertSame('SHDC-Test••••9988', $createdToken->subscriber_label);

        // Admin in Manajemen Token can paste the raw SHDC token in search and find the mapped token!
        Livewire::test(ManageTokens::class)
            ->set('filterSearch', 'SHDC-TestSearch9988')
            ->call('applyListFilters')
            ->assertSee($createdToken->code);

        // Resetting an expired exhausted token from Manajemen Token table with extend_2d revives it to Active
        $expiredToken = Token::query()->create([
            'code' => 'EXPRESET01',
            'max_uses' => 3,
            'used_count' => 3,
            'status' => TokenStatus::Exhausted,
            'source_trigger' => SourceTrigger::Manual,
            'expires_at' => now()->subDay(),
        ]);

        Livewire::test(ManageTokens::class)
            ->assertSee('EXPIRED')
            ->callTableAction('reset_quota', $expiredToken, data: [
                'expiry_action' => 'extend_2d',
            ])
            ->assertHasNoTableActionErrors();

        $freshExpired = $expiredToken->fresh();
        $this->assertSame(0, $freshExpired->used_count);
        $this->assertSame(TokenStatus::Active, $freshExpired->status);
        $this->assertTrue($freshExpired->expires_at?->isFuture());

        // Outbound Tes Koneksi VAS modal sends signed ping cleanly
        Http::fake([
            'https://vas-panel.example.test/ping' => Http::response(['status' => 'ok'], 200),
        ]);

        Livewire::test(ManageVasTriggers::class)
            ->callAction('test_outbound_callback', data: [
                'callback_url' => 'https://vas-panel.example.test/ping',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Koneksi ke Dashboard VAS berhasil!');
    }
}
