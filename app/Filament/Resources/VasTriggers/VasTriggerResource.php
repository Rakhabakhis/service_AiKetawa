<?php

namespace App\Filament\Resources\VasTriggers;

use App\Enums\SourceTrigger;
use App\Filament\Resources\VasTriggers\Pages\ManageVasTriggers;
use App\Models\VasTrigger;
use App\Services\Content\SiteSettingService;
use App\Services\Vas\VasTriggerService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class VasTriggerResource extends Resource
{
    protected static ?string $model = VasTrigger::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static string|UnitEnum|null $navigationGroup = 'SISTEM';

    protected static ?string $navigationLabel = 'Mapping Trigger VAS';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $sourceOptions = collect(SourceTrigger::cases())
            ->reject(fn (SourceTrigger $case): bool => $case === SourceTrigger::Manual)
            ->mapWithKeys(fn (SourceTrigger $case): array => [$case->value => $case->label()])
            ->all();

        return $schema
            ->components([
                Section::make('Identitas Trigger')
                    ->columns(2)
                    ->schema([
                        TextInput::make('trigger_code')
                            ->label('Kode Trigger (Unik)')
                            ->placeholder('REG_2D / RENEW_2D / UNREG_2D')
                            ->required()
                            ->maxLength(64)
                            ->unique(ignoreRecord: true)
                            ->helperText('Otomatis diformat huruf kapital. Dikirim di field trigger_code oleh Dashboard VAS.'),
                        TextInput::make('name')
                            ->label('Nama Layanan / Trigger')
                            ->placeholder('Contoh: Renewal AI Ketawa 2 Hari')
                            ->required()
                            ->maxLength(120),
                        Select::make('event_type')
                            ->label('Jenis Event VAS')
                            ->options([
                                'reg' => 'REG (Registrasi Baru)',
                                'renewal' => 'RENEWAL (Perpanjangan Siklus)',
                                'unreg' => 'UNREG (Berhenti / Revoke Token Aktif)',
                                'promo' => 'PROMO / Klaim Khusus',
                                'content_only' => 'CONTENT PUSH (Konten SMS/WA)',
                            ])
                            ->default('reg')
                            ->live()
                            ->required(),
                        Select::make('source_trigger')
                            ->label('Sumber Billing / Channel')
                            ->options($sourceOptions)
                            ->default(SourceTrigger::Dcb->value)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Trigger Aktif')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
                Section::make('Aturan Token & Siklus Renewal')
                    ->columns(2)
                    ->visible(fn (Get $get): bool => $get('event_type') !== 'unreg')
                    ->schema([
                        Select::make('action_type')
                            ->label('Output Saat API Di-Trigger')
                            ->options([
                                'issue_token' => 'Terbitkan Token Saja',
                                'token_and_content' => 'Token Baru + Konten Jokes Sekaligus',
                                'generate_content' => 'Generate Konten Jokes Saja (Tanpa Token)',
                            ])
                            ->default('issue_token')
                            ->live()
                            ->required(),
                        Select::make('renewal_policy')
                            ->label('Kebijakan Renewal (Per 2 Hari)')
                            ->options([
                                'issue_new' => 'Terbitkan Kode Token Baru Tiap Siklus',
                                'extend_existing' => 'Perpanjang Masa Aktif & Reset Kuota Token Lama',
                            ])
                            ->default('issue_new')
                            ->visible(fn (Get $get): bool => in_array($get('action_type'), ['issue_token', 'token_and_content'], true))
                            ->live()
                            ->required(),
                        TextInput::make('default_max_uses')
                            ->label('Kuota Prompt AI per Token (Opsional)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100)
                            ->nullable()
                            ->placeholder(fn (SiteSettingService $s): string => 'Default global (' . $s->getDefaultTokenMaxUses() . 'x)')
                            ->helperText('Kosongkan untuk mengikuti setting global Default Kuota Token.'),
                        TextInput::make('default_expires_in_days')
                            ->label('Masa Berlaku Token (Hari)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->default(fn (SiteSettingService $s): int => max(1, $s->getDefaultTokenExpiresDays()))
                            ->suffix('hari')
                            ->required(),
                        Toggle::make('revoke_previous_on_issue')
                            ->label('Otomatis Revoke Token Lama Saat Terbit Token Baru')
                            ->helperText('Nonaktif = sisa kuota lama dibiarkan sampai expired alami. Aktif = token aktif sebelumnya langsung dicabut.')
                            ->visible(fn (Get $get): bool => in_array($get('action_type'), ['issue_token', 'token_and_content'], true) && $get('renewal_policy') === 'issue_new')
                            ->default(false),
                        Toggle::make('include_magic_url')
                            ->label('Sertakan magic_url di Response API')
                            ->helperText('Mengembalikan link ?token=KODE di JSON response untuk kemudahan klik dari SMS/WA.')
                            ->visible(fn (Get $get): bool => in_array($get('action_type'), ['issue_token', 'token_and_content'], true))
                            ->default(true),
                    ]),
                Section::make('Konfigurasi Konten Otomatis (Service Konten VAS)')
                    ->columns(2)
                    ->visible(fn (Get $get): bool => $get('event_type') !== 'unreg' && in_array($get('action_type'), ['generate_content', 'token_and_content'], true))
                    ->schema([
                        Select::make('category_id')
                            ->label('Kategori Konten Default (Opsional)')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->placeholder('Bebas / semua kategori'),
                        TextInput::make('max_content_chars')
                            ->label('Batas Karakter (Opsional, misal 150 untuk SMS MT)')
                            ->numeric()
                            ->minValue(60)
                            ->maxValue(600)
                            ->nullable()
                            ->suffix('karakter'),
                        Textarea::make('content_prompt')
                            ->label('Arahan Prompt Khusus (Opsional)')
                            ->rows(2)
                            ->columnSpanFull()
                            ->placeholder('Misal: Buat jokes singkat tentang kerjaan kantor yang cocok dikirim via SMS MT.'),
                        Toggle::make('fast_fallback_from_bank')
                            ->label('Fallback Cepat ke Bank Jokes Statis (Anti-Timeout Gateway)')
                            ->helperText('Jika AI gagal atau tidak tersedia, langsung ambil jokes terbit yang aman dari bank database.')
                            ->columnSpanFull()
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->striped()
            ->paginated([15, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('trigger_code')
                    ->label('TRIGGER_CODE')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->color('primary')
                    ->copyable()
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('name')
                    ->label('NAMA_MAPPING')
                    ->limit(32)
                    ->tooltip(fn (VasTrigger $record): string => $record->name),
                TextColumn::make('event_type')
                    ->label('EVENT')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (string $state): string => strtoupper($state))
                    ->color(fn (string $state): string => match ($state) {
                        'unreg' => 'danger',
                        'renewal' => 'info',
                        'promo' => 'warning',
                        default => 'success',
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('action_type')
                    ->label('AKSI_API')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (VasTrigger $record): string => $record->event_type === 'unreg'
                        ? 'REVOKE_TOKEN'
                        : match ($record->action_type) {
                            'token_and_content' => 'TOKEN+KONTEN',
                            'generate_content' => 'KONTEN',
                            default => 'TOKEN',
                        })
                    ->color(fn (VasTrigger $record): string => $record->event_type === 'unreg' ? 'danger' : 'gray')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('renewal_summary')
                    ->label('RENEWAL_POLICY')
                    ->state(function (VasTrigger $record): string {
                        if ($record->event_type === 'unreg' || $record->action_type === 'generate_content') {
                            return '—';
                        }

                        if ($record->renewal_policy === 'extend_existing') {
                            return 'Extend Token Lama';
                        }

                        return $record->revoke_previous_on_issue ? 'Baru (Revoke Lama)' : 'Baru (Keep Lama)';
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('quota_expiry')
                    ->label('KUOTA/EXP')
                    ->fontFamily('mono')
                    ->alignCenter()
                    ->state(function (VasTrigger $record): string {
                        if ($record->event_type === 'unreg' || $record->action_type === 'generate_content') {
                            return $record->max_content_chars ? "≤{$record->max_content_chars}ch" : '—';
                        }

                        $q = $record->default_max_uses !== null ? "{$record->default_max_uses}x" : 'Def';

                        return "{$q} / {$record->default_expires_in_days}d";
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('include_magic_url')
                    ->label('MAGIC_URL')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (bool $state, VasTrigger $record): string => ($record->event_type === 'unreg' || $record->action_type === 'generate_content')
                        ? '—'
                        : ($state ? 'YA' : 'TIDAK'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('hit_count')
                    ->label('HIT')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('is_active')
                    ->label('STATUS')
                    ->badge()
                    ->alignCenter()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'AKTIF' : 'NONAKTIF')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
            ])
            ->recordActions([
                Action::make('test_trigger')
                    ->label('Simulasi Trigger')
                    ->iconButton()
                    ->size('xs')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->color('info')
                    ->tooltip('Simulasi Trigger API VAS')
                    ->modalHeading(fn (VasTrigger $record): string => "Simulasi Trigger: {$record->trigger_code}")
                    ->modalSubmitActionLabel('Jalankan Simulasi')
                    ->schema([
                        TextInput::make('subscriber_id')
                            ->label('Subscriber ID / Token SHDC / MSISDN')
                            ->placeholder('Contoh: SHDC-TNedTGM4LyHJx6t atau 6281234567890')
                            ->required(),
                        TextInput::make('reference_id')
                            ->label('Reference / TRX ID Unik')
                            ->default(fn (): string => 'SIM-' . now('Asia/Jakarta')->format('YmdHis') . '-' . random_int(100, 999))
                            ->required(),
                        Toggle::make('dry_run')
                            ->label('Mode Dry-Run (Simulasi Tanpa Simpan ke DB)')
                            ->helperText('Aktif = hanya menguji mapping & melihat preview JSON tanpa menambah token asli atau menaikkan hit counter.')
                            ->default(true),
                    ])
                    ->action(function (VasTrigger $record, array $data, VasTriggerService $service): void {
                        $dryRun = (bool) ($data['dry_run'] ?? true);

                        $result = $service->execute(
                            input: [
                                'trigger_code' => $record->trigger_code,
                                'subscriber_id' => $data['subscriber_id'],
                                'reference_id' => $data['reference_id'],
                            ],
                            dryRun: $dryRun,
                        );

                        if (! ($result['ok'] ?? false)) {
                            Notification::make()
                                ->title((string) ($result['message'] ?? 'Simulasi gagal.'))
                                ->danger()
                                ->send();

                            return;
                        }

                        $lines = [];
                        if ($dryRun) {
                            $lines[] = '[DRY-RUN: tidak disimpan ke DB]';
                        }
                        if (isset($result['token']['code'])) {
                            $lines[] = "Token: {$result['token']['code']}";
                        }
                        if (isset($result['revoked_count'])) {
                            $lines[] = $dryRun
                                ? "Token akan direvoke: {$result['revoked_count']}"
                                : "Token direvoke: {$result['revoked_count']}";
                        }
                        if (isset($result['content']['text'])) {
                            $lines[] = 'Konten: ' . mb_strimwidth((string) $result['content']['text'], 0, 120, '...');
                        }

                        Notification::make()
                            ->title("Simulasi {$record->trigger_code} sukses!")
                            ->body(implode(' | ', $lines))
                            ->success()
                            ->send();
                    }),
                Action::make('toggle_active')
                    ->label(fn (VasTrigger $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->iconButton()
                    ->size('xs')
                    ->icon(fn (VasTrigger $record) => $record->is_active
                        ? Heroicon::OutlinedPauseCircle
                        : Heroicon::OutlinedCheckCircle)
                    ->color(fn (VasTrigger $record): string => $record->is_active ? 'gray' : 'success')
                    ->tooltip(fn (VasTrigger $record): string => $record->is_active
                        ? 'Nonaktifkan mapping trigger ini'
                        : 'Aktifkan kembali mapping trigger ini')
                    ->action(function (VasTrigger $record): void {
                        $next = ! $record->is_active;
                        $record->update(['is_active' => $next]);

                        Notification::make()
                            ->title("Trigger {$record->trigger_code} " . ($next ? 'diaktifkan.' : 'dinonaktifkan.'))
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->label('Ubah')
                    ->iconButton()
                    ->tooltip('Ubah Mapping Trigger')
                    ->size('xs'),
                DeleteAction::make()
                    ->label('Hapus')
                    ->iconButton()
                    ->tooltip('Hapus Mapping Trigger')
                    ->size('xs'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate_selected')
                        ->label('Aktifkan yang dipilih')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            VasTrigger::query()->whereIn('id', $records->pluck('id')->all())->update(['is_active' => true]);
                            Notification::make()->title($records->count() . ' trigger diaktifkan.')->success()->send();
                        }),
                    BulkAction::make('deactivate_selected')
                        ->label('Nonaktifkan yang dipilih')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('warning')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            VasTrigger::query()->whereIn('id', $records->pluck('id')->all())->update(['is_active' => false]);
                            Notification::make()->title($records->count() . ' trigger dinonaktifkan.')->success()->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageVasTriggers::route('/'),
        ];
    }
}
