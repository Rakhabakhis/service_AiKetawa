<?php

namespace App\Filament\Resources\LeaderboardScores;

use App\Filament\Resources\LeaderboardScores\Pages\ListLeaderboardScores;
use App\Models\LeaderboardScore;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LeaderboardScoreResource extends Resource
{
    protected static ?string $model = LeaderboardScore::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'OPERASIONAL';

    protected static ?string $navigationLabel = 'Leaderboard MSISDN';

    protected static ?int $navigationSort = 3;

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('total_points', 'desc')
            ->striped()
            ->paginated([15, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->recordUrl(null)
            ->columns([
                TextColumn::make('period_key')
                    ->label('PERIODE')
                    ->badge()
                    ->color('info')
                    ->fontFamily('mono')
                    ->sortable(),
                TextColumn::make('display_name')
                    ->label('NICKNAME')
                    ->weight('bold')
                    ->color('primary')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('subscriber_label')
                    ->label('ID_SUBSCRIBER')
                    ->fontFamily('mono')
                    ->color('gray')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('total_points')
                    ->label('TOTAL_POIN')
                    ->numeric()
                    ->weight('bold')
                    ->color('success')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('ai_prompts_count')
                    ->label('PROMPT_AI')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('tokens_activated_count')
                    ->label('TOKEN_AKTIF')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('quizzes_completed_count')
                    ->label('KUIS')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('last_activity_at')
                    ->label('AKTIVITAS_TERAKHIR')
                    ->dateTime('d/m/y H:i')
                    ->timezone('Asia/Jakarta')
                    ->fontFamily('mono')
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('period_key')
                    ->label('Periode')
                    ->options(fn (): array => LeaderboardScore::query()
                        ->select('period_key')
                        ->distinct()
                        ->orderByDesc('period_key')
                        ->pluck('period_key', 'period_key')
                        ->all()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeaderboardScores::route('/'),
        ];
    }
}
