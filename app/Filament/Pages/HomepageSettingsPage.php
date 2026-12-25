<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Services\Content\SiteSettingService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class HomepageSettingsPage extends Page
{
    protected string $view = 'filament.pages.homepage-settings-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'KONTEN';

    protected static ?string $navigationLabel = 'Manajemen Homepage';

    protected static ?string $title = 'Manajemen Homepage';

    protected static ?int $navigationSort = 4;

    public const string DEFAULT_HERO_TITLE = 'Lagi Butuh Hiburan? Yuk, Ketawa Bareng AI!';

    public const string DEFAULT_HERO_SUBTITLE = 'AI Ketawa siap menemani hari-harimu dengan jokes lucu, konten kocak, dan hiburan yang bikin senyum setiap saat.';

    public const string DEFAULT_HERO_PLACEHOLDER = 'Mau jokes tentang apa hari ini?';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(SiteSettingService $settingService): void
    {
        $premium = $settingService->getPremiumPopupConfig();
        $promo = $settingService->getLeaderboardPromoConfig();
        $quizHook = $settingService->getHomeQuizHookConfig();

        $this->form->fill([
            'hero_image_path' => $settingService->get('hero_image_path'),
            'hero_image_opacity' => $this->clampPercentage($settingService->get('hero_image_opacity'), 35, 0, 100),
            'hero_overlay_opacity' => $this->clampPercentage($settingService->get('hero_overlay_opacity'), 75, 0, 95),
            'hero_title' => $settingService->get('hero_title') ?: self::DEFAULT_HERO_TITLE,
            'hero_subtitle' => $settingService->get('hero_subtitle') ?: self::DEFAULT_HERO_SUBTITLE,
            'hero_prompt_placeholder' => $settingService->get('hero_prompt_placeholder') ?: self::DEFAULT_HERO_PLACEHOLDER,
            'home_quiz_hook_enabled' => $quizHook['enabled'] ? '1' : '0',
            'home_quiz_hook_badge' => $quizHook['badge'],
            'home_quiz_hook_title' => $quizHook['title'],
            'home_quiz_hook_subtitle' => $quizHook['subtitle'],
            'home_quiz_hook_cta_label' => $quizHook['cta_label'],
            'home_quiz_preview_count' => (string) $quizHook['preview_count'],
            'premium_popup_title' => $premium['title'],
            'premium_popup_subtitle' => $premium['subtitle'],
            'premium_popup_benefits' => implode("\n", $premium['benefits']),
            'premium_popup_badge_text' => $premium['badge_text'],
            'premium_popup_mascot_path' => $settingService->get('premium_popup_mascot_path'),
            'premium_popup_price' => $premium['price'],
            'premium_popup_period' => $premium['period'],
            'premium_popup_billing_note' => $premium['billing_note'],
            'premium_popup_cta_label' => $premium['cta_label'],
            'premium_popup_terms_label' => $premium['terms_label'],
            'leaderboard_promo_enabled' => $promo['enabled'] ? '1' : '0',
            'leaderboard_promo_badge' => $promo['badge'],
            'leaderboard_promo_title' => $promo['title'],
            'leaderboard_promo_description' => $promo['description'],
            'leaderboard_promo_cta_label' => $promo['cta_label'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Latar Belakang Hero & Kontrol Keterbacaan')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('hero_image_path')
                            ->label('Gambar Latar Hero Beranda (Lokal, Non-CDN)')
                            ->disk('public')
                            ->directory('hero')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->live()
                            ->columnSpanFull()
                            ->helperText('Format JPG, PNG, atau WebP (maks. 2 MB). Kosongkan untuk memakai gambar bawaan (/images/hero-ketawa.jpg).'),
                        TextInput::make('hero_image_opacity')
                            ->label('Opacity Gambar Latar (%)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(5)
                            ->suffix('%')
                            ->live(onBlur: false)
                            ->required()
                            ->helperText('Disarankan 25%–50% agar gambar tetap terlihat tanpa mengganggu teks.'),
                        TextInput::make('hero_overlay_opacity')
                            ->label('Ketebalan Overlay Navy (%)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(95)
                            ->step(5)
                            ->suffix('%')
                            ->live(onBlur: false)
                            ->required()
                            ->helperText('Lapisan biru gelap pelindung kontras teks putih (disarankan 65%–85%).'),
                    ]),
                Section::make('Teks Hero Beranda')
                    ->columns(2)
                    ->schema([
                        TextInput::make('hero_title')
                            ->label('Judul Utama Hero')
                            ->maxLength(120)
                            ->live(onBlur: true)
                            ->required(),
                        TextInput::make('hero_prompt_placeholder')
                            ->label('Placeholder Kolom Tanya AI')
                            ->maxLength(100)
                            ->live(onBlur: true)
                            ->required(),
                        Textarea::make('hero_subtitle')
                            ->label('Subjudul Hero')
                            ->rows(2)
                            ->maxLength(260)
                            ->live(onBlur: true)
                            ->columnSpanFull()
                            ->required(),
                    ]),
                Section::make('Hook & Teaser Kuis di Beranda')
                    ->description('Atur seberapa banyak paket kuis yang dipratinjau di beranda (sisanya diarahkan ke halaman Kuis).')
                    ->columns(2)
                    ->schema([
                        Select::make('home_quiz_hook_enabled')
                            ->label('Tampilkan Section Kuis di Beranda')
                            ->options([
                                '1' => 'Aktif',
                                '0' => 'Nonaktif',
                            ])
                            ->required(),
                        Select::make('home_quiz_preview_count')
                            ->label('Jumlah Paket Preview di Beranda')
                            ->options([
                                '0' => '0 (Hanya Banner Hook — langsung ke /kuis)',
                                '1' => '1 Paket Preview Ringkas',
                                '2' => '2 Paket Preview Ringkas (Disarankan)',
                                '3' => '3 Paket Preview Ringkas',
                            ])
                            ->required(),
                        TextInput::make('home_quiz_hook_badge')
                            ->label('Teks Badge Hook Kuis')
                            ->maxLength(60)
                            ->required(),
                        TextInput::make('home_quiz_hook_cta_label')
                            ->label('Teks Tombol Menuju Halaman Kuis')
                            ->maxLength(60)
                            ->required(),
                        TextInput::make('home_quiz_hook_title')
                            ->label('Judul Ajakan Hook Kuis')
                            ->maxLength(120)
                            ->columnSpanFull()
                            ->required(),
                        Textarea::make('home_quiz_hook_subtitle')
                            ->label('Subjudul / Deskripsi Hook Kuis')
                            ->rows(2)
                            ->maxLength(220)
                            ->columnSpanFull()
                            ->required(),
                    ]),
                Section::make('Popup Fitur Premium (Tampilan Penawaran Publik)')
                    ->description('Mengatur konten popup Fitur Premium untuk pengunjung tanpa token atau yang telah mencapai batas klik publik.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('premium_popup_title')
                            ->label('Judul Popup')
                            ->maxLength(60)
                            ->required(),
                        TextInput::make('premium_popup_badge_text')
                            ->label('Teks Balon Kuning')
                            ->maxLength(80)
                            ->required(),
                        Textarea::make('premium_popup_subtitle')
                            ->label('Subjudul Popup')
                            ->rows(2)
                            ->maxLength(160)
                            ->columnSpanFull()
                            ->required(),
                        Textarea::make('premium_popup_benefits')
                            ->label('Daftar Keunggulan (1 poin per baris)')
                            ->rows(5)
                            ->columnSpanFull()
                            ->required(),
                        FileUpload::make('premium_popup_mascot_path')
                            ->label('Gambar Maskot Popup (Opsional, Non-CDN)')
                            ->disk('public')
                            ->directory('premium')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->columnSpanFull()
                            ->helperText('Kosongkan untuk memakai maskot 3D bawaan (/images/premium-mascot.jpg).'),
                        TextInput::make('premium_popup_price')
                            ->label('Harga Paket')
                            ->maxLength(40)
                            ->required(),
                        TextInput::make('premium_popup_period')
                            ->label('Periode Paket')
                            ->maxLength(40)
                            ->required(),
                        TextInput::make('premium_popup_billing_note')
                            ->label('Catatan Pembayaran')
                            ->maxLength(120)
                            ->columnSpanFull()
                            ->required(),
                        TextInput::make('premium_popup_cta_label')
                            ->label('Teks Tombol Aktivasi (Merah)')
                            ->maxLength(60)
                            ->required(),
                        TextInput::make('premium_popup_terms_label')
                            ->label('Teks Tautan Ketentuan')
                            ->maxLength(80)
                            ->required(),
                    ]),
                Section::make('Promo & Ajakan Leaderboard Publik')
                    ->description('Teks ajakan dan iming-iming di kartu Leaderboard agar pengunjung publik tertarik berlangganan.')
                    ->columns(2)
                    ->schema([
                        Select::make('leaderboard_promo_enabled')
                            ->label('Tampilkan Banner Ajakan Leaderboard')
                            ->options([
                                '1' => 'Aktif',
                                '0' => 'Nonaktif',
                            ])
                            ->required(),
                        TextInput::make('leaderboard_promo_badge')
                            ->label('Badge Promo Leaderboard')
                            ->maxLength(60)
                            ->required(),
                        TextInput::make('leaderboard_promo_title')
                            ->label('Judul Ajakan Leaderboard')
                            ->maxLength(140)
                            ->columnSpanFull()
                            ->required(),
                        Textarea::make('leaderboard_promo_description')
                            ->label('Deskripsi Singkat Leaderboard')
                            ->rows(2)
                            ->maxLength(220)
                            ->columnSpanFull()
                            ->required(),
                        TextInput::make('leaderboard_promo_cta_label')
                            ->label('Teks Tombol CTA Leaderboard')
                            ->maxLength(60)
                            ->columnSpanFull()
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function getPreviewImageUrl(): string
    {
        $raw = $this->data['hero_image_path'] ?? null;
        if (is_array($raw)) {
            $raw = reset($raw) ?: null;
        }

        if ($raw instanceof TemporaryUploadedFile) {
            return $raw->temporaryUrl();
        }

        if (is_string($raw) && $raw !== '' && Storage::disk('public')->exists($raw)) {
            return Storage::disk('public')->url($raw);
        }

        return asset('images/hero-ketawa.jpg');
    }

    public function save(SiteSettingService $settingService): void
    {
        $state = $this->form->getState();

        $oldPath = $settingService->get('hero_image_path');
        $rawNewPath = $state['hero_image_path'] ?? null;
        if (is_array($rawNewPath)) {
            $rawNewPath = reset($rawNewPath) ?: null;
        }
        $newPath = filled($rawNewPath) ? (string) $rawNewPath : null;

        if (filled($oldPath) && $oldPath !== $newPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        $oldMascotPath = $settingService->get('premium_popup_mascot_path');
        $rawMascotPath = $state['premium_popup_mascot_path'] ?? null;
        if (is_array($rawMascotPath)) {
            $rawMascotPath = reset($rawMascotPath) ?: null;
        }
        $newMascotPath = filled($rawMascotPath) ? (string) $rawMascotPath : null;

        if (filled($oldMascotPath) && $oldMascotPath !== $newMascotPath && Storage::disk('public')->exists($oldMascotPath)) {
            Storage::disk('public')->delete($oldMascotPath);
        }

        $imageOpacity = $this->clampPercentage($state['hero_image_opacity'] ?? 35, 35, 0, 100);
        $overlayOpacity = $this->clampPercentage($state['hero_overlay_opacity'] ?? 75, 75, 0, 95);

        $pairs = [
            'hero_image_path' => $newPath,
            'hero_image_opacity' => (string) $imageOpacity,
            'hero_overlay_opacity' => (string) $overlayOpacity,
            'hero_title' => trim((string) ($state['hero_title'] ?? self::DEFAULT_HERO_TITLE)) ?: self::DEFAULT_HERO_TITLE,
            'hero_subtitle' => trim((string) ($state['hero_subtitle'] ?? self::DEFAULT_HERO_SUBTITLE)) ?: self::DEFAULT_HERO_SUBTITLE,
            'hero_prompt_placeholder' => trim((string) ($state['hero_prompt_placeholder'] ?? self::DEFAULT_HERO_PLACEHOLDER)) ?: self::DEFAULT_HERO_PLACEHOLDER,
            'home_quiz_hook_enabled' => (string) ($state['home_quiz_hook_enabled'] ?? '1'),
            'home_quiz_hook_badge' => trim((string) ($state['home_quiz_hook_badge'] ?? '🏆 Challenge Berhadiah Poin')),
            'home_quiz_hook_title' => trim((string) ($state['home_quiz_hook_title'] ?? 'Uji Wawasan & Kumpulkan Poin Leaderboard!')),
            'home_quiz_hook_subtitle' => trim((string) ($state['home_quiz_hook_subtitle'] ?? 'Pilih paket Challenge seru. Setiap jawaban benar langsung menjadi poin Leaderboard (tanpa potong kuota AI).')),
            'home_quiz_hook_cta_label' => trim((string) ($state['home_quiz_hook_cta_label'] ?? 'Lihat Semua Paket Challenge Kuis')),
            'home_quiz_preview_count' => (string) max(0, min(3, (int) ($state['home_quiz_preview_count'] ?? 2))),
            'premium_popup_title' => trim((string) ($state['premium_popup_title'] ?? 'Fitur Premium')),
            'premium_popup_subtitle' => trim((string) ($state['premium_popup_subtitle'] ?? 'Nikmati lebih banyak tawa dengan AI Ketawa Premium!')),
            'premium_popup_benefits' => trim((string) ($state['premium_popup_benefits'] ?? '')),
            'premium_popup_badge_text' => trim((string) ($state['premium_popup_badge_text'] ?? 'Lebih banyak jokes, lebih banyak tawa!')),
            'premium_popup_mascot_path' => $newMascotPath,
            'premium_popup_price' => trim((string) ($state['premium_popup_price'] ?? 'Rp2.000')),
            'premium_popup_period' => trim((string) ($state['premium_popup_period'] ?? '/ 2 hari')),
            'premium_popup_billing_note' => trim((string) ($state['premium_popup_billing_note'] ?? 'Langganan mudah melalui pulsa Telkomsel (DCB)')),
            'premium_popup_cta_label' => trim((string) ($state['premium_popup_cta_label'] ?? 'Aktifkan Sekarang')),
            'premium_popup_terms_label' => trim((string) ($state['premium_popup_terms_label'] ?? 'Lihat detail harga & ketentuan >')),
            'leaderboard_promo_enabled' => (string) ($state['leaderboard_promo_enabled'] ?? '1'),
            'leaderboard_promo_badge' => trim((string) ($state['leaderboard_promo_badge'] ?? '🏆 Edisi Spesial Bulan Ini')),
            'leaderboard_promo_title' => trim((string) ($state['leaderboard_promo_title'] ?? 'Kejar Top 10 & Raih Kejutan Menarik dari AI Ketawa × Telkomsel!')),
            'leaderboard_promo_description' => trim((string) ($state['leaderboard_promo_description'] ?? 'Aktifkan paket untuk ikut kumpulkan poin dari setiap Tanya AI dan Kuis seru.')),
            'leaderboard_promo_cta_label' => trim((string) ($state['leaderboard_promo_cta_label'] ?? 'Aktifkan Paket Sekarang')),
        ];

        foreach ($pairs as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }

        Notification::make()
            ->title('Pengaturan Manajemen Homepage berhasil disimpan.')
            ->success()
            ->send();
    }

    private function clampPercentage(mixed $value, int $default, int $min, int $max): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }
}
