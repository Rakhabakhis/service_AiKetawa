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
            TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s'),
            TextEntry::make('token.code')->label('Kode Token'),
            TextEntry::make('category')->label('Kategori')->placeholder('-'),
            TextEntry::make('prompt_topic')->label('Topik Prompt'),
            TextEntry::make('ai_provider')->label('AI Provider'),
            IconEntry::make('is_fallback')->label('Fallback')->boolean(),
            TextEntry::make('ai_status')->label('Status'),
            TextEntry::make('error_code')->label('Error Code')->placeholder('-'),
            TextEntry::make('response_time_ms')->label('Latency (ms)'),
            TextEntry::make('ip_address')->label('IP Address')->placeholder('-'),
        ]);
    }
}
