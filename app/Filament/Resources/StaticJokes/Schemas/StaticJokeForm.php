<?php

namespace App\Filament\Resources\StaticJokes\Schemas;

use App\Enums\AccessLevel;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class StaticJokeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('access_level')
                    ->label('Hak Akses')
                    ->options(collect(AccessLevel::cases())->mapWithKeys(fn (AccessLevel $case) => [$case->value => $case->label()])->all())
                    ->default(AccessLevel::Public->value)
                    ->required(),
                Textarea::make('content')
                    ->label('Konten Jokes')
                    ->rows(4)
                    ->columnSpanFull()
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Set $set, ?string $state, ?string $old): void {
                        if ($state && blank($old)) {
                            $set('slug', Str::slug(Str::limit($state, 48, '')) . '-' . Str::lower(Str::random(5)));
                        }
                    }),
                TextInput::make('slug')
                    ->label('Slug URL Share')
                    ->required()
                    ->maxLength(160)
                    ->unique(ignoreRecord: true),
                DateTimePicker::make('published_at')
                    ->label('Jadwal Tayang')
                    ->timezone('Asia/Jakarta')
                    ->default(now())
                    ->nullable()
                    ->helperText('Kosongkan untuk menyimpan sebagai Draft / Review Admin.'),
                Toggle::make('is_daily_featured')
                    ->label('Tandai sebagai Jokes Hari Ini')
                    ->columnSpanFull()
                    ->default(false),
            ]);
    }
}
