<?php

namespace App\Filament\Resources\TokenLogs\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class TokenLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')
                ->label('Waktu (WIB)')
                ->dateTime('d M Y H:i:s')
                ->timezone('Asia/Jakarta'),
            TextEntry::make('token.code')
                ->label('Kode Token')
                ->fontFamily('mono')
                ->placeholder('-'),
            TextEntry::make('category')
                ->label('Mood / Kategori')
                ->placeholder('-'),
            TextEntry::make('prompt_topic')
                ->label('Topik Prompt')
                ->columnSpanFull(),
            TextEntry::make('ai_provider')
                ->label('AI Provider')
                ->formatStateUsing(fn (string $state): string => strtoupper($state)),
            IconEntry::make('is_fallback')
                ->label('Pakai Fallback')
                ->boolean(),
            TextEntry::make('ai_status')
                ->label('Status')
                ->badge()
                ->color(fn (string $state): string => match ($state) {
                    'success' => 'success',
                    'blocked_output' => 'warning',
                    default => 'danger',
                }),
            TextEntry::make('error_code')
                ->label('Error Code')
                ->fontFamily('mono')
                ->placeholder('-'),
            TextEntry::make('response_time_ms')
                ->label('Latency')
                ->suffix(' ms'),
            TextEntry::make('ip_address')
                ->label('IP Address')
                ->fontFamily('mono')
                ->placeholder('-'),
        ]);
    }
}
