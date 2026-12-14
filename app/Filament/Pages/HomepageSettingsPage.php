<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Services\Content\SiteSettingService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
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
        $this->form->fill([
            'hero_image_path' => $settingService->get('hero_image_path'),
            'hero_image_opacity' => $this->clampPercentage($settingService->get('hero_image_opacity'), 35, 0, 100),
            'hero_overlay_opacity' => $this->clampPercentage($settingService->get('hero_overlay_opacity'), 75, 0, 95),
            'hero_title' => $settingService->get('hero_title') ?: self::DEFAULT_HERO_TITLE,
            'hero_subtitle' => $settingService->get('hero_subtitle') ?: self::DEFAULT_HERO_SUBTITLE,
            'hero_prompt_placeholder' => $settingService->get('hero_prompt_placeholder') ?: self::DEFAULT_HERO_PLACEHOLDER,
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

        $imageOpacity = $this->clampPercentage($state['hero_image_opacity'] ?? 35, 35, 0, 100);
        $overlayOpacity = $this->clampPercentage($state['hero_overlay_opacity'] ?? 75, 75, 0, 95);

        $pairs = [
            'hero_image_path' => $newPath,
            'hero_image_opacity' => (string) $imageOpacity,
            'hero_overlay_opacity' => (string) $overlayOpacity,
            'hero_title' => trim((string) ($state['hero_title'] ?? self::DEFAULT_HERO_TITLE)) ?: self::DEFAULT_HERO_TITLE,
            'hero_subtitle' => trim((string) ($state['hero_subtitle'] ?? self::DEFAULT_HERO_SUBTITLE)) ?: self::DEFAULT_HERO_SUBTITLE,
            'hero_prompt_placeholder' => trim((string) ($state['hero_prompt_placeholder'] ?? self::DEFAULT_HERO_PLACEHOLDER)) ?: self::DEFAULT_HERO_PLACEHOLDER,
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
