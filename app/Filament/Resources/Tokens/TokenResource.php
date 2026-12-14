<?php

namespace App\Filament\Resources\Tokens;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Filament\Resources\Tokens\Pages\ManageTokens;
use App\Models\Token;
use App\Services\Token\TokenService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class TokenResource extends Resource
{
    protected static ?string $model = Token::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Token & Monitoring';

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
            ->columns([
                TextColumn::make('code')
                    ->label('Kode Token')
                    ->searchable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->weight('bold'),
                TextColumn::make('quota')
                    ->label('Kuota (Terpakai / Maks)')
                    ->state(fn (Token $record): string => "{$record->used_count} / {$record->max_uses}"),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (TokenStatus $state): string => $state->label())
                    ->color(fn (TokenStatus $state): string => $state->color()),
                TextColumn::make('source_trigger')
                    ->label('Sumber Trigger')
                    ->formatStateUsing(fn (SourceTrigger $state): string => $state->label()),
                TextColumn::make('reference_id')
                    ->label('Reference ID')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('expires_at')
                    ->label('Kedaluwarsa')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Tanpa batas'),
                TextColumn::make('last_used_at')
                    ->label('Terakhir Dipakai')
                    ->since()
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(collect(TokenStatus::cases())->mapWithKeys(fn (TokenStatus $case) => [$case->value => $case->label()])->all()),
                SelectFilter::make('source_trigger')
                    ->label('Sumber Trigger')
                    ->options(collect(SourceTrigger::cases())->mapWithKeys(fn (SourceTrigger $case) => [$case->value => $case->label()])->all()),
            ])
            ->recordActions([
                Action::make('top_up')
                    ->label('Top-up')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('success')
                    ->visible(fn (Token $record): bool => $record->status !== TokenStatus::Revoked)
                    ->schema([
                        TextInput::make('additional_uses')
                            ->label('Tambah Kuota')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(3)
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
                    ->label('Reset Kuota')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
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
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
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
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTokens::route('/'),
        ];
    }
}
