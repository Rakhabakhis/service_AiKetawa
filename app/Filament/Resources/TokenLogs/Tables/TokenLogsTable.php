<?php

namespace App\Filament\Resources\TokenLogs\Tables;

use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TokenLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),
                TextColumn::make('token.code')
                    ->label('Kode Token')
                    ->searchable()
                    ->fontFamily('mono'),
                TextColumn::make('category')
                    ->label('Mood/Kategori')
                    ->placeholder('-'),
                TextColumn::make('prompt_topic')
                    ->label('Topik Prompt')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('ai_provider')
                    ->label('Provider')
                    ->badge(),
                IconColumn::make('is_fallback')
                    ->label('Fallback')
                    ->boolean(),
                TextColumn::make('ai_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'blocked_output' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('error_code')
                    ->label('Error Code')
                    ->placeholder('-'),
                TextColumn::make('response_time_ms')
                    ->label('Latency')
                    ->suffix(' ms')
                    ->sortable(),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('ai_status')
                    ->label('Status')
                    ->options([
                        'success' => 'Success',
                        'failed' => 'Failed',
                        'blocked_output' => 'Blocked Output',
                    ]),
                SelectFilter::make('ai_provider')
                    ->label('Provider')
                    ->options([
                        'gemini' => 'Gemini',
                        'openai' => 'OpenAI',
                    ]),
                TernaryFilter::make('is_fallback')
                    ->label('Pakai Fallback'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
