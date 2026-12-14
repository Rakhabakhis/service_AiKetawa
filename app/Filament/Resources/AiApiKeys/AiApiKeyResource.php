<?php

namespace App\Filament\Resources\AiApiKeys;

use App\Filament\Resources\AiApiKeys\Pages\ManageAiApiKeys;
use App\Models\AiApiKey;
use App\Services\Ai\AiKeyPoolService;
use App\Services\Ai\AiProviderManager;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class AiApiKeyResource extends Resource
{
    protected static ?string $model = AiApiKey::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'SISTEM';

    protected static ?string $navigationLabel = 'API Keys AI';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('provider')
                    ->label('Provider / Format API')
                    ->options([
                        'openai' => 'OpenAI / Compatible (GPT, TokenHarbor, OpenRouter, Groq)',
                        'gemini' => 'Google Gemini',
                    ])
                    ->required(),
                TextInput::make('label')
                    ->label('Label / Nama Project')
                    ->placeholder('Contoh: TokenHarbor Utama atau GPT Resmi')
                    ->required()
                    ->maxLength(100),
                TextInput::make('api_key')
                    ->label('API Key (Write-Only & Terenkripsi)')
                    ->password()
                    ->revealable()
                    ->columnSpanFull()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                    ->placeholder('Kosongkan saat edit jika tidak ingin mengganti key')
                    ->helperText('Key disimpan terenkripsi AES-256 di database dan tidak pernah dikirim ulang ke browser saat edit.'),
                TextInput::make('base_url')
                    ->label('Base URL Endpoint (Opsional)')
                    ->url()
                    ->maxLength(255)
                    ->placeholder('https://tokenharbor.ai/v1')
                    ->helperText('Kosongkan untuk OpenAI GPT resmi atau Gemini resmi. Untuk TokenHarbor isi: https://tokenharbor.ai/v1')
                    ->rules([
                        static fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (! is_string($value) || trim($value) === '') {
                                return;
                            }

                            $parts = parse_url($value);
                            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
                            $host = strtolower((string) ($parts['host'] ?? ''));

                            if ($scheme !== 'https') {
                                $fail('Base URL wajib menggunakan protokol HTTPS.');

                                return;
                            }

                            if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
                                $fail('Base URL tidak boleh mengarah ke host lokal.');

                                return;
                            }

                            if (filter_var($host, FILTER_VALIDATE_IP) && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                                $fail('Base URL tidak boleh mengarah ke IP privat atau internal.');
                            }
                        },
                    ]),
                TextInput::make('model')
                    ->label('Override Model (Opsional)')
                    ->datalist(fn (?AiApiKey $record): array => is_array($record?->available_models) ? $record->available_models : [])
                    ->placeholder('Contoh: gpt-4o-mini, gemini-2.5-flash, atau model ID TokenHarbor')
                    ->helperText('Klik ikon "Import Model" di tabel untuk mengambil daftar model langsung dari API Key.')
                    ->maxLength(100),
                TextInput::make('priority')
                    ->label('Prioritas Urutan')
                    ->numeric()
                    ->minValue(1)
                    ->default(10)
                    ->helperText('Angka lebih kecil diprioritaskan terlebih dahulu.')
                    ->required(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->striped()
            ->paginated([15, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('priority')
                    ->label('PRIO')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('provider')
                    ->label('PROVIDER')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'openai' ? 'OPENAI' : 'GEMINI')
                    ->color(fn (string $state): string => $state === 'gemini' ? 'info' : 'success')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('label')
                    ->label('LABEL')
                    ->weight('bold')
                    ->color('primary'),
                TextColumn::make('masked_key')
                    ->label('MASKED_KEY')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('base_url')
                    ->label('ENDPOINT')
                    ->fontFamily('mono')
                    ->formatStateUsing(function (?string $state): ?string {
                        if (blank($state)) {
                            return null;
                        }

                        $host = parse_url($state, PHP_URL_HOST);

                        return is_string($host) && $host !== '' ? $host : $state;
                    })
                    ->placeholder('default resmi')
                    ->tooltip(fn (AiApiKey $record): ?string => $record->base_url ?: 'Menggunakan endpoint resmi provider')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('model')
                    ->label('MODEL')
                    ->fontFamily('mono')
                    ->placeholder('Default .env')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('available_models_count')
                    ->label('CATALOG')
                    ->badge()
                    ->alignCenter()
                    ->state(fn (AiApiKey $record): string => is_array($record->available_models) && $record->available_models !== []
                        ? count($record->available_models).' model'
                        : 'Belum')
                    ->color(fn (AiApiKey $record): string => is_array($record->available_models) && $record->available_models !== [] ? 'info' : 'gray')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('pool_status')
                    ->label('STATUS')
                    ->badge()
                    ->alignCenter()
                    ->state(function (AiApiKey $record): string {
                        if (! $record->is_active) {
                            return 'NONAKTIF';
                        }

                        if ($record->cooldown_until !== null && $record->cooldown_until->isFuture()) {
                            return 'COOLDOWN';
                        }

                        return 'AKTIF';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'AKTIF' => 'success',
                        'COOLDOWN' => 'warning',
                        default => 'gray',
                    })
                    ->tooltip(function (AiApiKey $record): string {
                        if (! $record->is_active) {
                            return 'Key dinonaktifkan sementara oleh admin.';
                        }

                        if ($record->cooldown_until !== null && $record->cooldown_until->isFuture()) {
                            return 'Cooldown hingga '.$record->cooldown_until->timezone('Asia/Jakarta')->format('d/m/y H:i:s').' WIB';
                        }

                        $lastUsed = $record->last_used_at?->timezone('Asia/Jakarta')->format('d/m/y H:i:s').' WIB';

                        return $record->last_used_at ? "Sehat • Terakhir dipakai: {$lastUsed}" : 'Sehat • Siap digunakan';
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('usage_count')
                    ->label('HIT')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('last_error_code')
                    ->label('LAST_ERR')
                    ->badge()
                    ->color(fn (?string $state): string => filled($state) ? 'danger' : 'gray')
                    ->placeholder('-')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
            ])
            ->recordActions([
                Action::make('import_models')
                    ->label('Import Model')
                    ->iconButton()
                    ->size('xs')
                    ->icon(Heroicon::OutlinedCloudArrowDown)
                    ->color('primary')
                    ->tooltip('Import & Pilih Model dari API')
                    ->modalHeading('Import & Pilih Model dari API')
                    ->modalSubmitActionLabel('Simpan Model')
                    ->mountUsing(function (Schema $schema, AiApiKey $record, AiProviderManager $providerManager): void {
                        $result = $providerManager
                            ->resolveProvider($record->provider)
                            ->listModels((string) $record->api_key, $record->base_url);

                        if ($result['success']) {
                            $record->available_models = $result['models'];
                            $record->save();

                            Notification::make()
                                ->title('Berhasil mengimpor '.count($result['models']).' model dari API.')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Gagal mengambil daftar model: '.($result['error_message'] ?? 'Unknown error'))
                                ->danger()
                                ->send();
                        }

                        $schema->fill([
                            'model' => $record->model,
                        ]);
                    })
                    ->schema(function (AiApiKey $record): array {
                        $models = is_array($record->available_models) ? $record->available_models : [];
                        if ($record->model && ! in_array($record->model, $models, true)) {
                            array_unshift($models, $record->model);
                        }

                        if ($models === []) {
                            return [
                                Placeholder::make('no_models')
                                    ->label('Daftar Model Kosong')
                                    ->content('Belum ada model yang berhasil diimpor. Periksa API Key dan Base URL lalu coba lagi.'),
                            ];
                        }

                        return [
                            Select::make('model')
                                ->label('Pilih Model Tersedia ('.count($models).')')
                                ->options(array_combine($models, $models))
                                ->searchable()
                                ->required(),
                        ];
                    })
                    ->action(function (AiApiKey $record, array $data): void {
                        if (blank($data['model'] ?? null)) {
                            return;
                        }

                        $record->model = (string) $data['model'];
                        $record->save();

                        Notification::make()
                            ->title("Model aktif untuk {$record->label} diset ke {$record->model}.")
                            ->success()
                            ->send();
                    }),
                Action::make('test_connection')
                    ->label('Tes Koneksi')
                    ->iconButton()
                    ->size('xs')
                    ->icon(Heroicon::OutlinedBolt)
                    ->color('info')
                    ->tooltip('Tes Koneksi API Key')
                    ->action(function (AiApiKey $record, AiProviderManager $providerManager, AiKeyPoolService $keyPoolService): void {
                        $options = [
                            'api_key' => (string) $record->api_key,
                            'max_tokens' => 30,
                            'temperature' => 0.2,
                        ];

                        if (filled($record->model)) {
                            $options['model'] = trim((string) $record->model);
                        }
                        if (filled($record->base_url)) {
                            $options['base_url'] = rtrim(trim((string) $record->base_url), '/');
                        }

                        $result = $providerManager
                            ->resolveProvider($record->provider)
                            ->generateJoke('Jawab singkat: OK', 'Tes koneksi API.', $options);

                        if ($result->success) {
                            if ($record->cooldown_until !== null || filled($record->last_error_code)) {
                                $keyPoolService->clearCooldown($record);
                            }

                            Notification::make()
                                ->title("Koneksi {$record->label} berhasil ({$result->latencyMs} ms).")
                                ->success()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title("Gagal ({$result->errorCode}): {$result->errorMessage}")
                            ->danger()
                            ->send();
                    }),
                Action::make('toggle_active')
                    ->label(fn (AiApiKey $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->iconButton()
                    ->size('xs')
                    ->icon(fn (AiApiKey $record) => $record->is_active
                        ? Heroicon::OutlinedPauseCircle
                        : Heroicon::OutlinedCheckCircle)
                    ->color(fn (AiApiKey $record): string => $record->is_active ? 'gray' : 'success')
                    ->tooltip(fn (AiApiKey $record): string => $record->is_active
                        ? 'Nonaktifkan key sementara'
                        : 'Aktifkan kembali key ini')
                    ->action(function (AiApiKey $record): void {
                        $next = ! $record->is_active;
                        $record->update(['is_active' => $next]);

                        Notification::make()
                            ->title($next ? "Key {$record->label} diaktifkan." : "Key {$record->label} dinonaktifkan.")
                            ->success()
                            ->send();
                    }),
                Action::make('reset_cooldown')
                    ->label('Reset Cooldown')
                    ->iconButton()
                    ->size('xs')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->tooltip('Reset status cooldown & error terakhir')
                    ->visible(fn (AiApiKey $record): bool => ($record->cooldown_until !== null && $record->cooldown_until->isFuture()) || filled($record->last_error_code))
                    ->action(function (AiApiKey $record, AiKeyPoolService $keyPoolService): void {
                        $keyPoolService->clearCooldown($record);

                        Notification::make()
                            ->title("Cooldown untuk {$record->label} berhasil direset.")
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->label('Ubah')
                    ->iconButton()
                    ->tooltip('Ubah API Key')
                    ->size('xs'),
                DeleteAction::make()
                    ->label('Hapus')
                    ->iconButton()
                    ->tooltip('Hapus API Key')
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
                            AiApiKey::query()->whereIn('id', $records->pluck('id')->all())->update(['is_active' => true]);
                            Notification::make()->title($records->count().' API Key diaktifkan.')->success()->send();
                        }),
                    BulkAction::make('deactivate_selected')
                        ->label('Nonaktifkan yang dipilih')
                        ->icon(Heroicon::OutlinedPauseCircle)
                        ->color('warning')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            AiApiKey::query()->whereIn('id', $records->pluck('id')->all())->update(['is_active' => false]);
                            Notification::make()->title($records->count().' API Key dinonaktifkan.')->success()->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAiApiKeys::route('/'),
        ];
    }
}
