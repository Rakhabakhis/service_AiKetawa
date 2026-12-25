<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Services\Content\SiteSettingService;
use App\Services\Security\ExternalHttpsUrlValidator;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Crypt;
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
            'token_default_expires_days' => $settingService->getDefaultTokenExpiresDays(),
            'public_joke_click_limit' => $settingService->getPublicJokeClickLimit(),
            'public_category_click_limit' => $settingService->getPublicCategoryClickLimit(),
            'public_joke_count_mode' => $settingService->getPublicJokeCountMode(),
            'quiz_requires_token' => $settingService->isQuizTokenRequired() ? '1' : '0',
            'entry_popup_mode' => $settingService->getEntryPopupConfig()['mode'],
            'entry_popup_delay_seconds' => $settingService->getEntryPopupConfig()['delay_seconds'],
            'entry_popup_frequency' => $settingService->getEntryPopupConfig()['frequency'],
            'entry_popup_strict' => $settingService->getEntryPopupConfig()['strict'] ? '1' : '0',
            'auto_daily_jokes_enabled' => $settingService->isAutoDailyJokesEnabled() ? '1' : '0',
            'auto_daily_jokes_publish_mode' => $settingService->getAutoDailyJokesPublishMode(),
            'auto_daily_jokes_featured_mode' => $settingService->getAutoDailyJokesFeaturedMode(),
            'auto_daily_quiz_enabled' => $settingService->isAutoDailyQuizEnabled() ? '1' : '0',
            'auto_daily_quiz_publish_mode' => $settingService->getAutoDailyQuizPublishMode(),
            'auto_daily_quiz_questions_count' => $settingService->getAutoDailyQuizQuestionsCount(),
            'auto_daily_quiz_points_per_correct' => $settingService->getAutoDailyQuizPointsPerCorrect(),
            'vas_magic_link_auto_login_enabled' => $settingService->isVasMagicLinkAutoLoginEnabled() ? '1' : '0',
            'vas_webhook_secret' => null,
            'vas_callback_url' => (string) ($settingService->getVasCallbackUrl() ?? ''),
            'vas_allowed_ips' => (string) $settingService->get('vas_allowed_ips', ''),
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
                        TextInput::make('token_default_expires_days')
                            ->label('Default Masa Berlaku Token Baru (Hari)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(365)
                            ->suffix('hari')
                            ->helperText('Default 1 hari (isi 0 jika ingin tanpa batas waktu). Berlaku untuk token baru jika tidak di-override.')
                            ->required(),
                    ]),
                Section::make('Pembatasan Akses Publik, Kuis & Auto-Popup Masuk')
                    ->description('Mengatur batas klik jokes gratis bagi pengunjung publik, pembatasan kuis, dan kapan popup Token / Fitur Premium ditampilkan.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('public_joke_click_limit')
                            ->label('Batas Klik Jokes Publik (0–50)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(50)
                            ->suffix('× / hari')
                            ->helperText('Contoh: 2 (klik ke-3 memicu Popup Fitur Premium). Isi 0 jika semua klik jokes wajib token.')
                            ->required(),
                        TextInput::make('public_category_click_limit')
                            ->label('Batas Tab Kategori Publik (0–20)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(20)
                            ->suffix('kategori')
                            ->helperText('Contoh: 2 (hanya bisa membuka 2 kategori; klik kategori ke-3 memicu Popup Fitur Premium).')
                            ->required(),
                        Select::make('public_joke_count_mode')
                            ->label('Mode Hitung Klik Publik')
                            ->options([
                                'unique_jokes' => 'Jokes Unik (Buka joke sama tidak kurangi kuota)',
                                'every_click' => 'Setiap Klik Terhitung',
                            ])
                            ->required(),
                        Select::make('quiz_requires_token')
                            ->label('Kebijakan Akses Kuis & Poin')
                            ->options([
                                '1' => 'Wajib Token Aktif (Publik tidak bisa main/dapat poin)',
                                '0' => 'Ikuti Pengaturan Akses Per Kuis',
                            ])
                            ->required(),
                        Select::make('entry_popup_mode')
                            ->label('Auto-Popup Pengunjung Non-Token')
                            ->options([
                                'premium_popup' => 'Popup Fitur Premium (Default)',
                                'token_prompt' => 'Langsung Buka Modal Masukkan Token',
                                'off' => 'Nonaktif (Hanya muncul saat limit/tombol diklik)',
                            ])
                            ->required(),
                        TextInput::make('entry_popup_delay_seconds')
                            ->label('Jeda Tampil Auto-Popup (detik)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(60)
                            ->suffix('detik')
                            ->helperText('0 = langsung muncul saat halaman dibuka.')
                            ->required(),
                        Select::make('entry_popup_frequency')
                            ->label('Frekuensi Auto-Popup')
                            ->options([
                                'once_per_session' => '1× Per Sesi Browser (Direkomendasikan)',
                                'once_per_day' => '1× Per Hari',
                                'always_until_token' => 'Selalu Tampil Hingga Token Aktif',
                            ])
                            ->required(),
                        Select::make('entry_popup_strict')
                            ->label('Kunci Popup Wajib Token')
                            ->options([
                                '0' => 'Bisa Ditutup (Default — tetap terbatasi di fitur)',
                                '1' => 'Wajib Token (Sembunyikan tombol tutup / blokir Esc)',
                            ])
                            ->helperText('Jika aktif, pengunjung non-token tidak dapat menutup popup sebelum memasukkan token atau klik Aktifkan Paket.')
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
                Section::make('Auto-Generate Paket Challenge Kuis Harian (1 Paket/Hari)')
                    ->description('Mengatur generator otomatis 1 paket kuis berisikan 10 soal pengetahuan umum per hari serta mode publikasi (langsung tayang atau butuh approval draft).')
                    ->columns(2)
                    ->schema([
                        Select::make('auto_daily_quiz_enabled')
                            ->label('Status Scheduler Kuis Harian (00:15 WIB)')
                            ->options([
                                '1' => 'Aktif (Generate 1 Paket/Hari)',
                                '0' => 'Nonaktif (Hanya Manual)',
                            ])
                            ->required(),
                        Select::make('auto_daily_quiz_publish_mode')
                            ->label('Mode Publikasi Paket Kuis AI')
                            ->options([
                                'auto_publish' => 'Langsung Tampil (Auto-Publish)',
                                'draft_review' => 'Masuk Draft / Butuh Approval Admin',
                            ])
                            ->helperText('Pilih Draft / Butuh Approval jika tim ingin memeriksa kebenaran kunci jawaban sebelum kuis tayang.')
                            ->required(),
                        TextInput::make('auto_daily_quiz_questions_count')
                            ->label('Jumlah Soal per Paket Harian (5–20)')
                            ->numeric()
                            ->minValue(5)
                            ->maxValue(20)
                            ->default(10)
                            ->suffix('soal')
                            ->required(),
                        TextInput::make('auto_daily_quiz_points_per_correct')
                            ->label('Poin per Jawaban Benar (1–10)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(10)
                            ->default(1)
                            ->suffix('poin/soal')
                            ->required(),
                    ]),
                Section::make('Integrasi VAS, Webhook & Magic Link')
                    ->description('Pengaturan API trigger VAS Dashboard, signature HMAC-SHA256, serta fitur auto-login Magic Link (?token=KODE).')
                    ->columns(2)
                    ->schema([
                        Select::make('vas_magic_link_auto_login_enabled')
                            ->label('Auto-Login Magic Link (/?token=KODE)')
                            ->options([
                                '1' => 'Aktif (Klik link langsung aktifkan sesi token)',
                                '0' => 'Nonaktif (User input kode manual)',
                            ])
                            ->helperText('Bila aktif, klik URL ?token=KODE dari SMS/WA langsung memverifikasi token (tanpa potong kuota) dan menyimpan cookie sesi.')
                            ->required(),
                        TextInput::make('vas_webhook_secret')
                            ->label('Webhook Secret VAS Override (Opsional, Write-Only)')
                            ->password()
                            ->revealable()
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->placeholder('Kosongkan jika tidak ingin mengubah secret')
                            ->helperText(fn (SiteSettingService $settingService): string => $settingService->hasCmsVasWebhookSecret()
                                ? 'Saat ini menggunakan secret terenkripsi di CMS (fallback .env WEBHOOK_SECRET tersedia).'
                                : 'Saat ini menggunakan fallback dari .env WEBHOOK_SECRET.'),
                        Textarea::make('vas_allowed_ips')
                            ->label('IP Allowlist Dashboard VAS (Opsional, pisahkan koma/baris baru)')
                            ->rows(2)
                            ->placeholder('Kosongkan untuk menerima semua IP yang lolos HMAC-SHA256, atau isi misal: 103.10.10.5, 127.0.0.1'),
                        TextInput::make('vas_callback_url')
                            ->label('Callback / Webhook URL Dashboard VAS (Opsional, HTTPS)')
                            ->url()
                            ->maxLength(255)
                            ->placeholder('https://vas-dashboard.domainanda.com/api/aiketawa/callback')
                            ->helperText('Digunakan untuk tombol Tes Koneksi VAS 2 arah dan callback hasil mode async.')
                            ->rules([ExternalHttpsUrlValidator::filamentRule('Callback URL VAS')]),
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
        $defaultExpiresDays = max(0, min(365, (int) ($state['token_default_expires_days'] ?? 1)));
        $publicLimit = max(0, min(50, (int) ($state['public_joke_click_limit'] ?? 2)));
        $publicCategoryLimit = max(0, min(20, (int) ($state['public_category_click_limit'] ?? 2)));
        $popupDelay = max(0, min(60, (int) ($state['entry_popup_delay_seconds'] ?? 0)));

        $pairs = [
            'global_access_mode' => (string) $state['global_access_mode'],
            'token_default_max_uses' => (string) $defaultMaxUses,
            'token_default_expires_days' => (string) $defaultExpiresDays,
            'public_joke_click_limit' => (string) $publicLimit,
            'public_category_click_limit' => (string) $publicCategoryLimit,
            'public_joke_count_mode' => (string) ($state['public_joke_count_mode'] ?? 'unique_jokes'),
            'quiz_requires_token' => (string) ($state['quiz_requires_token'] ?? '1'),
            'entry_popup_mode' => (string) ($state['entry_popup_mode'] ?? 'premium_popup'),
            'entry_popup_delay_seconds' => (string) $popupDelay,
            'entry_popup_frequency' => (string) ($state['entry_popup_frequency'] ?? 'once_per_session'),
            'entry_popup_strict' => (string) ($state['entry_popup_strict'] ?? '0'),
            'auto_daily_jokes_enabled' => (string) ($state['auto_daily_jokes_enabled'] ?? '1'),
            'auto_daily_jokes_publish_mode' => (string) ($state['auto_daily_jokes_publish_mode'] ?? 'auto_publish'),
            'auto_daily_jokes_featured_mode' => (string) ($state['auto_daily_jokes_featured_mode'] ?? 'rotate_one'),
            'auto_daily_quiz_enabled' => (string) ($state['auto_daily_quiz_enabled'] ?? '1'),
            'auto_daily_quiz_publish_mode' => (string) ($state['auto_daily_quiz_publish_mode'] ?? 'auto_publish'),
            'auto_daily_quiz_questions_count' => (string) max(5, min(20, (int) ($state['auto_daily_quiz_questions_count'] ?? 10))),
            'auto_daily_quiz_points_per_correct' => (string) max(1, min(10, (int) ($state['auto_daily_quiz_points_per_correct'] ?? 1))),
            'vas_magic_link_auto_login_enabled' => (string) ($state['vas_magic_link_auto_login_enabled'] ?? '1'),
            'vas_callback_url' => trim((string) ($state['vas_callback_url'] ?? '')),
            'vas_allowed_ips' => trim((string) ($state['vas_allowed_ips'] ?? '')),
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

        if (filled($state['vas_webhook_secret'] ?? null)) {
            $pairs['vas_webhook_secret'] = Crypt::encryptString(trim((string) $state['vas_webhook_secret']));
        }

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
