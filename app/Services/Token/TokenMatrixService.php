<?php

namespace App\Services\Token;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Models\Token;
use App\Models\TokenLog;
use Illuminate\Support\Carbon;

class TokenMatrixService
{
    /**
     * Bangun data matriks rekap periodik (Per Jam / Per Hari / Per Bulan).
     *
     * @return array<string, mixed>
     */
    public function build(string $granularity, ?string $fromDate = null, ?string $toDate = null): array
    {
        $tz = 'Asia/Jakarta';
        $todayJakarta = Carbon::now($tz)->startOfDay();

        $toJakarta = filled($toDate)
            ? Carbon::parse($toDate, $tz)->startOfDay()
            : $todayJakarta->copy();

        $fromJakarta = filled($fromDate)
            ? Carbon::parse($fromDate, $tz)->startOfDay()
            : $toJakarta->copy()->subDays(13);

        if ($fromJakarta->gt($toJakarta)) {
            [$fromJakarta, $toJakarta] = [$toJakarta->copy(), $fromJakarta->copy()];
        }

        // Batasi rentang harian maksimal 45 hari agar tabel matriks tetap responsif
        if ($granularity === 'daily' && $fromJakarta->diffInDays($toJakarta) > 45) {
            $fromJakarta = $toJakarta->copy()->subDays(45);
        }

        $columns = $this->buildColumns($granularity, $fromJakarta, $toJakarta, $todayJakarta);
        [$windowStartUtc, $windowEndUtc, $pgFormat] = $this->resolveQueryWindow($granularity, $fromJakarta, $toJakarta);

        $monthStartJakarta = $toJakarta->copy()->startOfMonth();
        $monthEndJakarta = $toJakarta->copy()->endOfMonth();
        $monthDaysDenominator = max(1, $monthStartJakarta->diffInDays(min($todayJakarta, $monthEndJakarta)) + 1);

        $platformData = $this->aggregateScope(
            pgFormat: $pgFormat,
            windowStartUtc: $windowStartUtc,
            windowEndUtc: $windowEndUtc,
            monthStartUtc: $monthStartJakarta->copy()->utc(),
            monthEndUtc: $monthEndJakarta->copy()->utc(),
            sourceTrigger: null,
        );

        $groups = [
            $this->formatGroupSection(
                title: 'RINGKASAN PLATFORM (SEMUA SUMBER)',
                columns: $columns,
                aggData: $platformData,
                monthDays: $monthDaysDenominator,
                includeAiStats: true,
            ),
        ];

        $activeSources = Token::query()
            ->select('source_trigger')
            ->whereBetween('created_at', [$windowStartUtc, $windowEndUtc])
            ->distinct()
            ->pluck('source_trigger');

        foreach ($activeSources as $sourceEnum) {
            $sourceValue = $sourceEnum instanceof SourceTrigger ? $sourceEnum->value : (string) $sourceEnum;
            $sourceLabel = $sourceEnum instanceof SourceTrigger ? strtoupper($sourceEnum->label()) : strtoupper($sourceValue);

            $sourceData = $this->aggregateScope(
                pgFormat: $pgFormat,
                windowStartUtc: $windowStartUtc,
                windowEndUtc: $windowEndUtc,
                monthStartUtc: $monthStartJakarta->copy()->utc(),
                monthEndUtc: $monthEndJakarta->copy()->utc(),
                sourceTrigger: $sourceValue,
            );

            $groups[] = $this->formatGroupSection(
                title: "SUMBER: {$sourceLabel}",
                columns: $columns,
                aggData: $sourceData,
                monthDays: $monthDaysDenominator,
                includeAiStats: false,
            );
        }

        $activeCount = Token::query()
            ->where('status', TokenStatus::Active)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        $revokedOrExpiredCount = Token::query()
            ->whereIn('status', [TokenStatus::Revoked->value, TokenStatus::Expired->value])
            ->count();

        return [
            'granularity' => $granularity,
            'fromDate' => $fromJakarta->format('Y-m-d'),
            'toDate' => $toJakarta->format('Y-m-d'),
            'monthLabel' => $toJakarta->locale('id')->translatedFormat('M Y'),
            'columns' => $columns,
            'groups' => $groups,
            'activeCount' => $activeCount,
            'inactiveIssueCount' => $revokedOrExpiredCount,
            'generatedAt' => Carbon::now($tz)->locale('id')->translatedFormat('d M Y, H:i:s').' WIB',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildColumns(string $granularity, Carbon $fromJakarta, Carbon $toJakarta, Carbon $todayJakarta): array
    {
        $columns = [];

        if ($granularity === 'hourly') {
            $currentHour = (int) Carbon::now('Asia/Jakarta')->format('H');
            $isTargetToday = $toJakarta->isSameDay($todayJakarta);

            for ($h = 23; $h >= 0; $h--) {
                $key = sprintf('%02d', $h);
                $columns[] = [
                    'key' => $key,
                    'top' => $key.':00',
                    'bottom' => $isTargetToday && $h === $currentHour ? 'Jam Ini' : $toJakarta->format('d/m'),
                    'highlight' => $isTargetToday && $h === $currentHour,
                ];
            }

            return $columns;
        }

        if ($granularity === 'monthly') {
            $cursor = $toJakarta->copy()->startOfMonth();
            for ($i = 0; $i < 12; $i++) {
                $isCurrentMonth = $cursor->format('Y-m') === $todayJakarta->format('Y-m');
                $columns[] = [
                    'key' => $cursor->format('Y-m'),
                    'top' => $isCurrentMonth ? 'Bulan Ini' : $cursor->format('m/y'),
                    'bottom' => $cursor->locale('id')->translatedFormat('M Y'),
                    'highlight' => $isCurrentMonth,
                ];
                $cursor->subMonth();
            }

            return $columns;
        }

        // Daily (default, terbaru di kiri setelah Bulan Ini)
        $cursor = $toJakarta->copy();
        while ($cursor->gte($fromJakarta)) {
            $isToday = $cursor->isSameDay($todayJakarta);
            $columns[] = [
                'key' => $cursor->format('Y-m-d'),
                'top' => $isToday ? 'Hari Ini' : $cursor->format('d'),
                'bottom' => $cursor->locale('id')->translatedFormat('D d/m'),
                'highlight' => $isToday,
            ];
            $cursor->subDay();
        }

        return $columns;
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveQueryWindow(string $granularity, Carbon $fromJakarta, Carbon $toJakarta): array
    {
        if ($granularity === 'hourly') {
            return [
                $toJakarta->copy()->startOfDay()->utc(),
                $toJakarta->copy()->endOfDay()->utc(),
                'HH24',
            ];
        }

        if ($granularity === 'monthly') {
            $start = $toJakarta->copy()->startOfMonth()->subMonths(11);

            return [
                $start->utc(),
                $toJakarta->copy()->endOfMonth()->utc(),
                'YYYY-MM',
            ];
        }

        return [
            $fromJakarta->copy()->startOfDay()->utc(),
            $toJakarta->copy()->endOfDay()->utc(),
            'YYYY-MM-DD',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function aggregateScope(
        string $pgFormat,
        Carbon $windowStartUtc,
        Carbon $windowEndUtc,
        Carbon $monthStartUtc,
        Carbon $monthEndUtc,
        ?string $sourceTrigger,
    ): array {
        $tokenPeriods = Token::query()
            ->selectRaw("
                TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', '{$pgFormat}') as period_key,
                COUNT(*) as tokens_created,
                COALESCE(SUM(max_uses), 0) as quota_created,
                COALESCE(SUM(used_count), 0) as quota_used,
                SUM(CASE WHEN status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) THEN 1 ELSE 0 END) as active_tokens,
                SUM(CASE WHEN status IN ('exhausted', 'expired') OR (status = 'active' AND expires_at IS NOT NULL AND expires_at <= NOW()) THEN 1 ELSE 0 END) as ended_tokens,
                SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) as revoked_tokens
            ")
            ->whereBetween('created_at', [$windowStartUtc, $windowEndUtc])
            ->when($sourceTrigger !== null, fn ($q) => $q->where('source_trigger', $sourceTrigger))
            ->groupBy('period_key')
            ->get()
            ->keyBy('period_key');

        $tokenMonth = Token::query()
            ->selectRaw("
                COUNT(*) as tokens_created,
                COALESCE(SUM(max_uses), 0) as quota_created,
                COALESCE(SUM(used_count), 0) as quota_used,
                SUM(CASE WHEN status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) THEN 1 ELSE 0 END) as active_tokens,
                SUM(CASE WHEN status IN ('exhausted', 'expired') OR (status = 'active' AND expires_at IS NOT NULL AND expires_at <= NOW()) THEN 1 ELSE 0 END) as ended_tokens,
                SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END) as revoked_tokens
            ")
            ->whereBetween('created_at', [$monthStartUtc, $monthEndUtc])
            ->when($sourceTrigger !== null, fn ($q) => $q->where('source_trigger', $sourceTrigger))
            ->first();

        $logPeriods = collect();
        $logMonth = null;

        if ($sourceTrigger === null) {
            $logPeriods = TokenLog::query()
                ->selectRaw("
                    TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', '{$pgFormat}') as period_key,
                    COUNT(*) as ai_total,
                    SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as ai_success,
                    SUM(CASE WHEN ai_status != 'success' THEN 1 ELSE 0 END) as ai_failed
                ")
                ->whereBetween('created_at', [$windowStartUtc, $windowEndUtc])
                ->groupBy('period_key')
                ->get()
                ->keyBy('period_key');

            $logMonth = TokenLog::query()
                ->selectRaw("
                    COUNT(*) as ai_total,
                    SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as ai_success,
                    SUM(CASE WHEN ai_status != 'success' THEN 1 ELSE 0 END) as ai_failed
                ")
                ->whereBetween('created_at', [$monthStartUtc, $monthEndUtc])
                ->first();
        }

        return [
            'tokenPeriods' => $tokenPeriods,
            'tokenMonth' => $tokenMonth,
            'logPeriods' => $logPeriods,
            'logMonth' => $logMonth,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @param  array<string, mixed>  $aggData
     * @return array<string, mixed>
     */
    private function formatGroupSection(
        string $title,
        array $columns,
        array $aggData,
        int $monthDays,
        bool $includeAiStats,
    ): array {
        $tp = $aggData['tokenPeriods'];
        $tm = $aggData['tokenMonth'];
        $lp = $aggData['logPeriods'];
        $lm = $aggData['logMonth'];

        $mTokens = (int) ($tm->tokens_created ?? 0);
        $mQuota = (int) ($tm->quota_created ?? 0);
        $mUsed = (int) ($tm->quota_used ?? 0);
        $mActive = (int) ($tm->active_tokens ?? 0);
        $mEnded = (int) ($tm->ended_tokens ?? 0);
        $mRevoked = (int) ($tm->revoked_tokens ?? 0);
        $mRedemption = $mQuota > 0 ? round(($mUsed / $mQuota) * 100, 1) : 0.0;

        $mAiTotal = (int) ($lm->ai_total ?? 0);
        $mAiOk = (int) ($lm->ai_success ?? 0);
        $mAiFail = (int) ($lm->ai_failed ?? 0);
        $mAiRate = $mAiTotal > 0 ? round(($mAiOk / $mAiTotal) * 100, 1) : 0.0;

        $metricDefs = [
            ['key' => 'tokens', 'label' => 'TOKEN TERBIT', 'type' => 'int', 'tone' => 'slate'],
            ['key' => 'quota', 'label' => 'KUOTA TERBIT', 'type' => 'int', 'tone' => 'slate'],
            ['key' => 'used', 'label' => 'KUOTA TERPAKAI', 'type' => 'int', 'tone' => 'sky'],
            ['key' => 'active', 'label' => 'TOKEN AKTIF', 'type' => 'int', 'tone' => 'emerald'],
            ['key' => 'ended', 'label' => 'HABIS / KEDALUWARSA', 'type' => 'int', 'tone' => 'amber'],
            ['key' => 'revoked', 'label' => 'DICABUT (REVOKED)', 'type' => 'int', 'tone' => 'rose'],
            ['key' => 'redemption', 'label' => 'REDEMPTION %', 'type' => 'pct', 'tone' => 'emerald'],
        ];

        if ($includeAiStats) {
            array_splice($metricDefs, 3, 0, [
                ['key' => 'ai_ok', 'label' => 'AI SUKSES', 'type' => 'int', 'tone' => 'emerald'],
                ['key' => 'ai_fail', 'label' => 'AI GAGAL / BLOKIR', 'type' => 'int', 'tone' => 'rose'],
            ]);
            $metricDefs[] = ['key' => 'ai_rate', 'label' => 'AI SUKSES %', 'type' => 'pct', 'tone' => 'sky'];
        }

        $rows = [];
        foreach ($metricDefs as $def) {
            $k = $def['key'];

            [$avgVal, $totVal] = match ($k) {
                'tokens' => [$this->fmtInt((int) round($mTokens / $monthDays)), $this->fmtInt($mTokens)],
                'quota' => [$this->fmtInt((int) round($mQuota / $monthDays)), $this->fmtInt($mQuota)],
                'used' => [$this->fmtInt((int) round($mUsed / $monthDays)), $this->fmtInt($mUsed)],
                'ai_ok' => [$this->fmtInt((int) round($mAiOk / $monthDays)), $this->fmtInt($mAiOk)],
                'ai_fail' => [$this->fmtInt((int) round($mAiFail / $monthDays)), $this->fmtInt($mAiFail)],
                'active' => [$this->fmtInt((int) round($mActive / $monthDays)), $this->fmtInt($mActive)],
                'ended' => [$this->fmtInt((int) round($mEnded / $monthDays)), $this->fmtInt($mEnded)],
                'revoked' => [$this->fmtInt((int) round($mRevoked / $monthDays)), $this->fmtInt($mRevoked)],
                'redemption' => [$this->fmtPct($mRedemption), $this->fmtPct($mRedemption)],
                'ai_rate' => [$this->fmtPct($mAiRate), $this->fmtPct($mAiRate)],
            };

            $cells = [];
            foreach ($columns as $col) {
                $tRow = $tp->get($col['key']);
                $lRow = $lp->get($col['key']);

                $cTokens = (int) ($tRow->tokens_created ?? 0);
                $cQuota = (int) ($tRow->quota_created ?? 0);
                $cUsed = (int) ($tRow->quota_used ?? 0);
                $cActive = (int) ($tRow->active_tokens ?? 0);
                $cEnded = (int) ($tRow->ended_tokens ?? 0);
                $cRevoked = (int) ($tRow->revoked_tokens ?? 0);
                $cRedemption = $cQuota > 0 ? round(($cUsed / $cQuota) * 100, 1) : 0.0;

                $cAiTotal = (int) ($lRow->ai_total ?? 0);
                $cAiOk = (int) ($lRow->ai_success ?? 0);
                $cAiFail = (int) ($lRow->ai_failed ?? 0);
                $cAiRate = $cAiTotal > 0 ? round(($cAiOk / $cAiTotal) * 100, 1) : 0.0;

                $cells[$col['key']] = match ($k) {
                    'tokens' => $this->fmtInt($cTokens),
                    'quota' => $this->fmtInt($cQuota),
                    'used' => $this->fmtInt($cUsed),
                    'ai_ok' => $this->fmtInt($cAiOk),
                    'ai_fail' => $this->fmtInt($cAiFail),
                    'active' => $this->fmtInt($cActive),
                    'ended' => $this->fmtInt($cEnded),
                    'revoked' => $this->fmtInt($cRevoked),
                    'redemption' => $this->fmtPct($cRedemption),
                    'ai_rate' => $this->fmtPct($cAiRate),
                };
            }

            $rows[] = [
                'label' => $def['label'],
                'tone' => $def['tone'],
                'avg' => $avgVal,
                'total' => $totVal,
                'cells' => $cells,
            ];
        }

        return [
            'title' => $title,
            'rows' => $rows,
        ];
    }

    private function fmtInt(int $val): string
    {
        return number_format($val, 0, ',', '.');
    }

    private function fmtPct(float $val): string
    {
        return number_format($val, 1, ',', '.').'%';
    }
}
