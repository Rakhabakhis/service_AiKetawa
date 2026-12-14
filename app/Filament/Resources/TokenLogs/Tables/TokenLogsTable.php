<?php

namespace App\Filament\Resources\TokenLogs\Tables;

use App\Models\TokenLog;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TokenLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->paginated([15, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->recordActionsColumnLabel('AKSI')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('created_at')
                    ->label('WAKTU')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->tooltip(fn (TokenLog $record): ?string => $record->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB')
                    ->sortable(),
                TextColumn::make('token.code')
                    ->label('KODE_TOKEN')
                    ->copyable()
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->color('primary')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->placeholder('-'),
                TextColumn::make('category')
                    ->label('MOOD')
                    ->badge()
                    ->color('gray')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->placeholder('-'),
                TextColumn::make('prompt_topic')
                    ->label('TOPIK_PROMPT')
                    ->limit(36)
                    ->tooltip(fn (TokenLog $record): string => $record->prompt_topic),
                TextColumn::make('ai_provider')
                    ->label('PROVIDER')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'gemini' ? 'info' : 'gray')
                    ->formatStateUsing(fn (string $state): string => strtoupper($state))
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('is_fallback')
                    ->label('ROUTING')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'FALLBACK' : 'PRIMARY')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'info')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('ai_status')
                    ->label('STATUS')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'success' => 'SUCCESS',
                        'blocked_output' => 'BLOCKED',
                        default => 'FAILED',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'blocked_output' => 'warning',
                        default => 'danger',
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap']),
                TextColumn::make('error_code')
                    ->label('ERR')
                    ->fontFamily('mono')
                    ->color('danger')
                    ->limit(14)
                    ->tooltip(fn (TokenLog $record): ?string => $record->error_code)
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->placeholder('-'),
                TextColumn::make('response_time_ms')
                    ->label('LATENCY')
                    ->suffix(' ms')
                    ->alignEnd()
                    ->fontFamily('mono')
                    ->color(fn (int $state): string => match (true) {
                        $state >= 5000 => 'danger',
                        $state >= 2000 => 'warning',
                        default => 'gray',
                    })
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->sortable(),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->fontFamily('mono')
                    ->extraHeaderAttributes(['class' => 'w-px whitespace-nowrap'])
                    ->extraCellAttributes(['class' => 'w-px whitespace-nowrap aiketawa-compact-date'])
                    ->placeholder('—'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Detail')
                    ->iconButton()
                    ->tooltip('Lihat Detail Log')
                    ->size('xs')
                    ->url(null),
            ]);
    }
}
