<?php

namespace Tests\Feature;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\SiteAndAiSettingsPage;
use App\Filament\Resources\AiApiKeys\AiApiKeyResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\StaticJokes\StaticJokeResource;
use App\Filament\Resources\TokenLogs\TokenLogResource;
use App\Filament\Resources\Tokens\Pages\ManageTokens;
use App\Filament\Resources\Tokens\TokenResource;
use App\Filament\Widgets\AiProviderPerformanceChart;
use App\Filament\Widgets\DailyActivityChart;
use App\Filament\Widgets\HourlyTrafficChart;
use App\Filament\Widgets\TokenSummaryChart;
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
        $this->get(CategoryResource::getUrl('index'))->assertOk();
        $this->get(StaticJokeResource::getUrl('index'))->assertOk();
        $this->get(SiteAndAiSettingsPage::getUrl())->assertOk();
        $this->get(AiApiKeyResource::getUrl('index'))->assertOk();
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
}
