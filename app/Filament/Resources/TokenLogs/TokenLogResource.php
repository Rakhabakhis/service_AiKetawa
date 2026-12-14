<?php

namespace App\Filament\Resources\TokenLogs;

use App\Filament\Resources\TokenLogs\Pages\ListTokenLogs;
use App\Filament\Resources\TokenLogs\Pages\ViewTokenLog;
use App\Filament\Resources\TokenLogs\Schemas\TokenLogInfolist;
use App\Filament\Resources\TokenLogs\Tables\TokenLogsTable;
use App\Models\TokenLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class TokenLogResource extends Resource
{
    protected static ?string $model = TokenLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Token & Monitoring';

    protected static ?string $navigationLabel = 'Log Aktivitas AI';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return TokenLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TokenLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTokenLogs::route('/'),
            'view' => ViewTokenLog::route('/{record}'),
        ];
    }
}
