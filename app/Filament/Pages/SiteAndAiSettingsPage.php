<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Services\Content\SiteSettingService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SiteAndAiSettingsPage extends Page
{
    protected string $view = 'filament.pages.site-and-ai-settings-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'SISTEM';

    protected static ?string $navigationLabel = 'Pengaturan Sistem & AI';

    protected static ?string $title = 'Pengaturan Sistem & AI';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(SiteSettingService $settingService): void
    {
        $packageInfo = json_decode((string) $settingService->get('package_info', '{}'), true) ?: [];

        $this->form->fill([
            'global_access_mode' => $settingService->getGlobalAccessMode(),
            'token_default_max_uses' => $settingService->getDefaultTokenMaxUses(),
            'auto_daily_jokes_enabled' => $settingService->isAutoDailyJokesEnabled() ? '1' : '0',
            'auto_daily_jokes_publish_mode' => $settingService->getAutoDailyJokesPublishMode(),
            'auto_daily_jokes_featured_mode' => $settingService->getAutoDailyJokesFeaturedMode(),
            'ai_primary_provider' => $settingService->get('ai_primary_provider', 'gemini'),
            'ai_fallback_provider' => $settingService->get('ai_fallback_provider', 'openai'),
            'ai_max_tokens' => $settingService->get('ai_max_tokens', '320'),
            'ai_temperature' => $settingService->get('ai_temperature', '0.85'),
            'ai_system_prompt' => $settingService->getSystemPrompt(),
            'content_blocklist' => $settingService->get('content_blocklist', ''),
            'package_title' => $packageInfo['title'] ?? 'Paket Token AI Ketawa',
            'package_price_label' => $packageInfo['price_label'] ?? 'Mulai Rp5.000 / 3x Generate AI',
            'package_activation_url' => $packageInfo['activation_url'] ?? '#aktivasi-paket',
            'faq_content' => $settingService->get('faq_content', '[]'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Mode Akses & Kuota Token')
                    ->columns(2)
                    ->schema([
                        Select::make('global_access_mode')
                            ->label('Mode Akses Global')
                            ->options([
                                'open_landing' => 'Open Landing, Gated AI (Default)',
                                'full_token_gated' => 'Full Token-Gated (Wajib Token di Awal)',
                            ])
                            ->required(),
                        TextInput::make('token_default_max_uses')
                            ->label('Default Kuota Prompt per Token Baru (1–100)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('× prompt')
                            ->helperText('Berlaku untuk semua token BARU (Manual & Webhook tanpa override). Token lama tetap mempertahankan kuotanya.')
                            ->required(),
                    ]),
                Section::make('Auto-Generate Jokes Harian (1 Konten/Hari/Kategori)')
                    ->description('Mengatur generator jokes harian otomatis per kategori beserta mode publikasi dan penandaan Jokes Hari Ini.')
                    ->columns(3)
                    ->schema([
                        Select::make('auto_daily_jokes_enabled')
                            ->label('Status Scheduler Harian (00:05 WIB)')
                            ->options([
                                '1' => 'Aktif (Generate 1 Konten/Kategori/Hari)',
                                '0' => 'Nonaktif (Hanya Manual)',
                            ])
                            ->required(),
                        Select::make('auto_daily_jokes_publish_mode')
                            ->label('Mode Publikasi Hasil AI')
                            ->options([
                                'auto_publish' => 'Otomatis Tayang (Auto-Publish)',
                                'draft_review' => 'Masuk Draft / Perlu Review Admin',
                            ])
                            ->helperText('Jika pilih Draft/Review, konten aman masuk status Draft dan baru tampil publik setelah di-Publish admin.')
                            ->required(),
                        Select::make('auto_daily_jokes_featured_mode')
                            ->label('Mode Penandaan Jokes Hari Ini')
                            ->options([
                                'rotate_one' => 'Rotasi 1 Kategori per Hari (Direkomendasikan)',
                                'first_category' => 'Kategori Urutan Pertama Saja',
                                'all_categories' => 'Semua Kategori yang Digenerate',
                                'none' => 'Tidak Otomatis (Atur Manual)',
                            ])
                            ->helperText('Menentukan joke kategori mana yang otomatis ditandai sebagai kartu Jokes Hari Ini.')
                            ->required(),
                    ]),
                Section::make('Konfigurasi AI & Guardrail')
                    ->columns(2)
                    ->schema([
                        Select::make('ai_primary_provider')
                            ->label('Provider AI Utama')
                            ->options([
                                'gemini' => 'Google Gemini',
                                'openai' => 'OpenAI / Compatible (GPT, TokenHarbor, dll.)',
                            ])
                            ->required(),
                        Select::make('ai_fallback_provider')
                            ->label('Provider AI Cadangan (Fallback)')
                            ->options([
                                'openai' => 'OpenAI / Compatible (GPT, TokenHarbor, dll.)',
                                'gemini' => 'Google Gemini',
                            ])
                            ->required(),
                        TextInput::make('ai_max_tokens')
                            ->label('Max Tokens (Disarankan 250–400)')
                            ->numeric()
                            ->minValue(100)
                            ->maxValue(1000)
                            ->required(),
                        TextInput::make('ai_temperature')
                            ->label('Temperature (0.0 – 1.2)')
                            ->numeric()
                            ->step('0.05')
                            ->minValue(0)
                            ->maxValue(1.5)
                            ->required(),
                        Textarea::make('ai_system_prompt')
                            ->label('System Prompt AI')
                            ->rows(6)
                            ->columnSpanFull()
                            ->required(),
                        Textarea::make('content_blocklist')
                            ->label('Daftar Kata Terlarang (Pisahkan dengan koma atau baris baru)')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),
                Section::make('Paket Langganan & FAQ')
                    ->columns(2)
                    ->schema([
                        TextInput::make('package_title')
                            ->label('Judul Paket')
                            ->required(),
                        TextInput::make('package_price_label')
                            ->label('Label Harga / Benefit')
                            ->required(),
                        TextInput::make('package_activation_url')
                            ->label('URL Tombol Aktivasi Paket')
                            ->columnSpanFull()
                            ->required(),
                        Textarea::make('faq_content')
                            ->label('Konten FAQ (JSON Array: [{"question":"...","answer":"..."}])')
                            ->rows(6)
                            ->columnSpanFull()
                            ->json()
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        $defaultMaxUses = max(1, min(100, (int) ($state['token_default_max_uses'] ?? 3)));

        $pairs = [
            'global_access_mode' => (string) $state['global_access_mode'],
            'token_default_max_uses' => (string) $defaultMaxUses,
            'auto_daily_jokes_enabled' => (string) ($state['auto_daily_jokes_enabled'] ?? '1'),
            'auto_daily_jokes_publish_mode' => (string) ($state['auto_daily_jokes_publish_mode'] ?? 'auto_publish'),
            'auto_daily_jokes_featured_mode' => (string) ($state['auto_daily_jokes_featured_mode'] ?? 'rotate_one'),
            'ai_primary_provider' => (string) $state['ai_primary_provider'],
            'ai_fallback_provider' => (string) $state['ai_fallback_provider'],
            'ai_max_tokens' => (string) $state['ai_max_tokens'],
            'ai_temperature' => (string) $state['ai_temperature'],
            'ai_system_prompt' => (string) $state['ai_system_prompt'],
            'content_blocklist' => (string) ($state['content_blocklist'] ?? ''),
            'faq_content' => (string) $state['faq_content'],
            'package_info' => json_encode([
                'title' => (string) $state['package_title'],
                'price_label' => (string) $state['package_price_label'],
                'activation_url' => (string) $state['package_activation_url'],
            ], JSON_UNESCAPED_UNICODE) ?: '{}',
        ];

        foreach ($pairs as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }

        Notification::make()
            ->title('Pengaturan Sistem & AI berhasil disimpan.')
            ->success()
            ->send();
    }
}
