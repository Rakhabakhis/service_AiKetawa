<?php

namespace App\Filament\Resources\AiApiKeys;

use App\Filament\Resources\AiApiKeys\Pages\ManageAiApiKeys;
use App\Models\AiApiKey;
use App\Services\Ai\AiKeyPoolService;
use App\Services\Ai\AiProviderManager;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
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
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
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
        return $schema->components([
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
                ->helperText('Klik tombol "Import Model" di tabel untuk mengambil daftar model langsung dari API Key.')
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
            ->columns([
                TextColumn::make('provider')
                    ->label('Provider')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'openai' ? 'OPENAI / COMPAT' : 'GEMINI')
                    ->color(fn (string $state): string => $state === 'gemini' ? 'info' : 'success'),
                TextColumn::make('label')
                    ->label('Label')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('masked_key')
                    ->label('Key (Masked)')
                    ->fontFamily('mono'),
                TextColumn::make('base_url')
                    ->label('Base URL')
                    ->limit(32)
                    ->placeholder('Default resmi'),
                TextColumn::make('model')
                    ->label('Model Aktif')
                    ->placeholder('Default .env'),
                TextColumn::make('available_models_count')
                    ->label('Model Terimport')
                    ->state(fn (AiApiKey $record): string => is_array($record->available_models) && $record->available_models !== []
                        ? count($record->available_models) . ' model'
                        : 'Belum')
                    ->badge()
                    ->color(fn (AiApiKey $record): string => is_array($record->available_models) && $record->available_models !== [] ? 'info' : 'gray'),
                TextColumn::make('priority')
                    ->label('Prioritas')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
                TextColumn::make('usage_count')
                    ->label('Pemakaian')
                    ->sortable(),
                TextColumn::make('cooldown_until')
                    ->label('Cooldown Hingga')
                    ->dateTime('d M Y H:i:s')
                    ->placeholder('-'),
                TextColumn::make('last_error_code')
                    ->label('Error Terakhir')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('provider')
                    ->label('Provider')
                    ->options([
                        'openai' => 'OpenAI / Compatible',
                        'gemini' => 'Google Gemini',
                    ]),
                TernaryFilter::make('is_active')
                    ->label('Aktif'),
            ])
            ->recordActions([
                Action::make('import_models')
                    ->label('Import Model')
                    ->icon(Heroicon::OutlinedCloudArrowDown)
                    ->color('primary')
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
                                ->title('Berhasil mengimpor ' . count($result['models']) . ' model dari API.')
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Gagal mengambil daftar model: ' . ($result['error_message'] ?? 'Unknown error'))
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
                                ->label('Pilih Model Tersedia (' . count($models) . ')')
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
                    ->icon(Heroicon::OutlinedBolt)
                    ->color('info')
                    ->action(function (AiApiKey $record, AiProviderManager $providerManager): void {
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
                Action::make('reset_cooldown')
                    ->label('Reset Cooldown')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->visible(fn (AiApiKey $record): bool => $record->cooldown_until !== null && $record->cooldown_until->isFuture())
                    ->action(function (AiApiKey $record, AiKeyPoolService $keyPoolService): void {
                        $keyPoolService->clearCooldown($record);

                        Notification::make()
                            ->title("Cooldown untuk {$record->label} berhasil direset.")
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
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
