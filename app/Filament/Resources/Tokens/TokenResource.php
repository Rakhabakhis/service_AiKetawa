<?php

namespace App\Filament\Resources\Tokens;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Filament\Resources\Tokens\Pages\ManageTokens;
use App\Models\Token;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class TokenResource extends Resource
{
    protected static ?string $model = Token::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'OPERASIONAL';

    protected static ?string $navigationLabel = 'Manajemen Token';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginated([15, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('code')
                    ->label('KODE_TOKEN')
                    ->copyable()
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->color('primary'),
                TextColumn::make('source_trigger')
                    ->label('SUMBER')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (SourceTrigger $state): string => match ($state) {
                        SourceTrigger::Manual => 'manual',
                        SourceTrigger::PaymentGateway => 'payment_gw',
                        SourceTrigger::Dcb => 'dcb_tsel',
                        SourceTrigger::Promo => 'promo',
                        SourceTrigger::Registration => 'register',
                    }),
                TextColumn::make('used_count')
                    ->label('TERPAKAI')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('max_uses')
                    ->label('MAKS')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('remaining')
                    ->label('SISA')
                    ->alignCenter()
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->state(fn (Token $record): int => max(0, $record->max_uses - $record->used_count)),
                TextColumn::make('status')
                    ->label('STATUS')
                    ->badge()
                    ->formatStateUsing(function (TokenStatus $state, Token $record): string {
                        if ($state === TokenStatus::Active && $record->expires_at?->isPast()) {
                            return 'EXPIRED';
                        }

                        return strtoupper($state->value);
                    })
                    ->color(function (TokenStatus $state, Token $record): string {
                        if ($state === TokenStatus::Active && $record->expires_at?->isPast()) {
                            return 'warning';
                        }

                        return $state->color();
                    }),
                TextColumn::make('reference_id')
                    ->label('REF_ID')
                    ->fontFamily('mono')
                    ->limit(14)
                    ->tooltip(fn (Token $record): ?string => $record->reference_id)
                    ->placeholder('-'),
                TextColumn::make('expires_at')
                    ->label('EXPIRED')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (Token $record): ?string => $record->expires_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'))
                    ->placeholder('—'),
                TextColumn::make('last_used_at')
                    ->label('LAST_USED')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (Token $record): ?string => $record->last_used_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'))
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('CREATED')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (Token $record): ?string => $record->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'))
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('top_up')
                    ->label('Top-up')
                    ->iconButton()
                    ->tooltip('Top-up kuota token')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('success')
                    ->size('xs')
                    ->visible(fn (Token $record): bool => $record->status !== TokenStatus::Revoked)
                    ->schema([
                        TextInput::make('additional_uses')
                            ->label('Tambah Kuota')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(fn (SiteSettingService $settingService): int => $settingService->getDefaultTokenMaxUses())
                            ->required(),
                        Textarea::make('note')
                            ->label('Catatan Admin (Opsional)')
                            ->maxLength(200),
                    ])
                    ->action(function (Token $record, array $data, TokenService $tokenService): void {
                        $tokenService->topUp(
                            $record,
                            (int) $data['additional_uses'],
                            $data['note'] ?? null,
                        );

                        Notification::make()
                            ->title("Kuota token {$record->code} berhasil ditambah.")
                            ->success()
                            ->send();
                    }),
                Action::make('reset_quota')
                    ->label('Reset')
                    ->iconButton()
                    ->tooltip('Reset kuota terpakai ke 0')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->size('xs')
                    ->requiresConfirmation()
                    ->visible(fn (Token $record): bool => $record->status !== TokenStatus::Revoked && $record->used_count > 0)
                    ->action(function (Token $record, TokenService $tokenService): void {
                        $tokenService->resetQuota($record, 'Reset kuota oleh admin');

                        Notification::make()
                            ->title("Kuota token {$record->code} direset ke 0/{$record->max_uses}.")
                            ->success()
                            ->send();
                    }),
                Action::make('revoke')
                    ->label('Revoke')
                    ->iconButton()
                    ->tooltip('Cabut (Revoke) token')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->size('xs')
                    ->requiresConfirmation()
                    ->visible(fn (Token $record): bool => $record->status !== TokenStatus::Revoked)
                    ->schema([
                        Textarea::make('note')
                            ->label('Alasan Pencabutan (Opsional)')
                            ->maxLength(200),
                    ])
                    ->action(function (Token $record, array $data, TokenService $tokenService): void {
                        $tokenService->revoke($record, $data['note'] ?? null);

                        Notification::make()
                            ->title("Token {$record->code} berhasil dicabut.")
                            ->danger()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_top_up')
                        ->label('Top-up Kuota Terpilih')
                        ->icon(Heroicon::OutlinedPlusCircle)
                        ->color('success')
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            TextInput::make('additional_uses')
                                ->label('Tambah Kuota per Token')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(100)
                                ->default(fn (SiteSettingService $settingService): int => $settingService->getDefaultTokenMaxUses())
                                ->required(),
                            Textarea::make('note')
                                ->label('Catatan Admin (Opsional)')
                                ->maxLength(200),
                        ])
                        ->action(function (Collection $records, array $data, TokenService $tokenService): void {
                            $added = 0;
                            $qty = (int) $data['additional_uses'];
                            foreach ($records as $record) {
                                if ($record instanceof Token && $record->status !== TokenStatus::Revoked) {
                                    $tokenService->topUp($record, $qty, $data['note'] ?? 'Bulk top-up dari tabel Manajemen Token');
                                    $added++;
                                }
                            }

                            Notification::make()
                                ->title("{$added} token ditambah +{$qty} kuota.")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('bulk_revoke')
                        ->label('Revoke Token Terpilih')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, TokenService $tokenService): void {
                            $revoked = 0;
                            foreach ($records as $record) {
                                if ($record instanceof Token && $record->status !== TokenStatus::Revoked) {
                                    $tokenService->revoke($record, 'Bulk revoke dari tabel Manajemen Token');
                                    $revoked++;
                                }
                            }

                            Notification::make()
                                ->title("{$revoked} token berhasil dicabut.")
                                ->warning()
                                ->send();
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTokens::route('/'),
        ];
    }
}
