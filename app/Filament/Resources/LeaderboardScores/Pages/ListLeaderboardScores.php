<?php

namespace App\Filament\Resources\LeaderboardScores\Pages;

use App\Filament\Resources\LeaderboardScores\LeaderboardScoreResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListLeaderboardScores extends ListRecords
{
    protected static string $resource = LeaderboardScoreResource::class;

    public function getTitle(): string
    {
        return 'Leaderboard MSISDN & Poin Subscriber';
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }
}
