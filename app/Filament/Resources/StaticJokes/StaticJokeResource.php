<?php

namespace App\Filament\Resources\StaticJokes;

use App\Filament\Resources\StaticJokes\Pages\CreateStaticJoke;
use App\Filament\Resources\StaticJokes\Pages\EditStaticJoke;
use App\Filament\Resources\StaticJokes\Pages\ListStaticJokes;
use App\Filament\Resources\StaticJokes\Schemas\StaticJokeForm;
use App\Filament\Resources\StaticJokes\Tables\StaticJokesTable;
use App\Models\StaticJoke;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class StaticJokeResource extends Resource
{
    protected static ?string $model = StaticJoke::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = 'Konten CMS';

    protected static ?string $navigationLabel = 'Jokes Statis';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return StaticJokeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StaticJokesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaticJokes::route('/'),
            'create' => CreateStaticJoke::route('/create'),
            'edit' => EditStaticJoke::route('/{record}/edit'),
        ];
    }
}
