<?php

namespace App\Filament\Resources\Quizzes\Tables;

use App\Enums\AccessLevel;
use App\Enums\QuizType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class QuizzesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Judul Kuis')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('quiz_type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (QuizType $state): string => $state->label())
                    ->color(fn (QuizType $state): string => $state->color()),
                TextColumn::make('access_level')
                    ->label('Akses')
                    ->badge()
                    ->formatStateUsing(fn (AccessLevel $state): string => $state->label())
                    ->color(fn (AccessLevel $state): string => $state->color()),
                TextColumn::make('questions_count')
                    ->label('Jumlah Soal')
                    ->counts('questions'),
                IconColumn::make('is_published')
                    ->label('Terbit')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('quiz_type')
                    ->label('Tipe Kuis')
                    ->options(collect(QuizType::cases())->mapWithKeys(fn (QuizType $case) => [$case->value => $case->label()])->all()),
                SelectFilter::make('access_level')
                    ->label('Hak Akses')
                    ->options(collect(AccessLevel::cases())->mapWithKeys(fn (AccessLevel $case) => [$case->value => $case->label()])->all()),
                TernaryFilter::make('is_published')
                    ->label('Status Terbit'),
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
