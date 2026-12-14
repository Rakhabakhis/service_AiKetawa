<?php

namespace App\Filament\Widgets;

use App\Enums\TokenStatus;
use App\Models\Token;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TokenStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $totalTokens = Token::query()->count();
        $activeTokens = Token::query()
            ->where('status', TokenStatus::Active)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->count();
        $exhaustedTokens = Token::query()->where('status', TokenStatus::Exhausted)->count();

        $totals = Token::query()
            ->selectRaw('COALESCE(SUM(max_uses), 0) as total_quota, COALESCE(SUM(used_count), 0) as total_used')
            ->first();

        $totalQuota = (int) ($totals->total_quota ?? 0);
        $totalUsed = (int) ($totals->total_used ?? 0);
        $redemptionRate = $totalQuota > 0 ? round(($totalUsed / $totalQuota) * 100, 1) : 0;

        return [
            Stat::make('Total Token Diterbitkan', number_format($totalTokens))
                ->description("{$totalQuota} total kuota AI"),
            Stat::make('Token Aktif', number_format($activeTokens))
                ->color('success')
                ->description('Siap dipakai pengguna'),
            Stat::make('Token Habis (Exhausted)', number_format($exhaustedTokens))
                ->color('warning'),
            Stat::make('Redemption Rate', "{$redemptionRate}%")
                ->description("{$totalUsed} dari {$totalQuota} kuota terpakai")
                ->color('info'),
        ];
    }
}
