<?php

namespace App\Filament\Resources\StaticJokes\Tables;

use App\Enums\AccessLevel;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class StaticJokesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('category.name')
                    ->label('Kategori')
                    ->sortable(),
                TextColumn::make('content')
                    ->label('Konten')
                    ->limit(65)
                    ->searchable(),
                TextColumn::make('access_level')
                    ->label('Akses')
                    ->badge()
                    ->formatStateUsing(fn (AccessLevel $state): string => $state->label())
                    ->color(fn (AccessLevel $state): string => $state->color()),
                IconColumn::make('is_daily_featured')
                    ->label('Jokes Hari Ini')
                    ->boolean(),
                TextColumn::make('likes_count')
                    ->label('Likes')
                    ->sortable(),
                TextColumn::make('published_at')
                    ->label('Jadwal Tayang')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name'),
                SelectFilter::make('access_level')
                    ->label('Hak Akses')
                    ->options(collect(AccessLevel::cases())->mapWithKeys(fn (AccessLevel $case) => [$case->value => $case->label()])->all()),
                TernaryFilter::make('is_daily_featured')
                    ->label('Jokes Hari Ini'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
