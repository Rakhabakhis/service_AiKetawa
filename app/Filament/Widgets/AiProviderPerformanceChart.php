<?php

namespace App\Filament\Widgets;

use App\Models\AiApiKey;
use App\Models\TokenLog;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class AiProviderPerformanceChart extends Widget
{
    protected string $view = 'filament.widgets.telemetry-breakdown';

    public ?string $filter = '30';

    protected static bool $isDiscovered = false;

    #[On('dashboard-tokens-updated')]
    public function refreshWidget(): void
    {
        // Re-render triggered automatically by Livewire
    }

    /**
     * @return array<string, mixed>
     */
    public function getBreakdownData(): array
    {
        $cooldownKeys = AiApiKey::query()
            ->where('is_active', true)
            ->whereNotNull('cooldown_until')
            ->where('cooldown_until', '>', now())
            ->count();

        $alertBadge = $cooldownKeys > 0 ? "{$cooldownKeys} Key Cooldown" : null;

        [$startUtc, $subtitle] = $this->resolveWindow();

        $agg = TokenLog::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as success_cnt,
                COALESCE(ROUND(AVG(response_time_ms)), 0) as avg_ms
            ")
            ->where('created_at', '>=', $startUtc)
            ->first();

        $total = (int) ($agg->total ?? 0);
        $success = (int) ($agg->success_cnt ?? 0);
        $avgMs = number_format((int) ($agg->avg_ms ?? 0), 0, ',', '.');
        $rate = $total > 0 ? number_format(round(($success / $total) * 100, 1), 1, ',', '.') : '0,0';

        $isMoodMode = $this->filter === 'mood';
        [$rows, $footerNote] = $isMoodMode
            ? $this->buildMoodRows($startUtc, $total)
            : $this->buildRoutingRows($startUtc, $total);

        return [
            'dotColor' => '#7c3aed',
            'title' => 'PERFORMA AI & MOOD POPULER',
            'alertBadge' => $alertBadge,
            'leftSummary' => $isMoodMode
                ? 'Top 5 Mood (30 Hari Terakhir)'
                : "Periode: {$subtitle}",
            'badges' => $isMoodMode
                ? [
                    [
                        'label' => 'Total '.number_format($total, 0, ',', '.').' Prompt',
                        'class' => 'border-violet-200/80 bg-violet-50/90 text-[#6d28d9]',
                    ],
                ]
                : [
                    [
                        'label' => "Success {$rate}%",
                        'class' => 'border-emerald-200/80 bg-emerald-50/90 text-emerald-800',
                    ],
                    [
                        'label' => "Avg {$avgMs} ms",
                        'class' => 'border-violet-200/80 bg-violet-50/90 text-[#6d28d9]',
                    ],
                ],
            'filters' => [
                '30' => '30 Hari',
                'today' => 'Hari Ini',
                'mood' => 'Mood',
            ],
            'rows' => $rows,
            'total' => $total,
            'footerNote' => $footerNote,
            'emptyMessage' => 'Belum ada aktivitas Tanya AI pada periode ini.',
        ];
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: ?string}
     */
    private function buildRoutingRows(Carbon $startUtc, int $total): array
    {
        $agg = TokenLog::query()
            ->selectRaw("
                SUM(CASE WHEN ai_status = 'success' AND NOT is_fallback THEN 1 ELSE 0 END) as primary_ok,
                SUM(CASE WHEN ai_status = 'success' AND is_fallback THEN 1 ELSE 0 END) as fallback_ok,
                SUM(CASE WHEN ai_status = 'blocked_output' THEN 1 ELSE 0 END) as blocked,
                SUM(CASE WHEN ai_status NOT IN ('success', 'blocked_output') THEN 1 ELSE 0 END) as failed,
                COALESCE(ROUND(AVG(CASE WHEN ai_status = 'success' AND NOT is_fallback THEN response_time_ms END)), 0) as primary_ms,
                COALESCE(ROUND(AVG(CASE WHEN ai_status = 'success' AND is_fallback THEN response_time_ms END)), 0) as fallback_ms,
                COALESCE(ROUND(AVG(CASE WHEN ai_status = 'blocked_output' THEN response_time_ms END)), 0) as blocked_ms,
                COALESCE(ROUND(AVG(CASE WHEN ai_status NOT IN ('success', 'blocked_output') THEN response_time_ms END)), 0) as failed_ms
            ")
            ->where('created_at', '>=', $startUtc)
            ->first();

        $topErrors = TokenLog::query()
            ->selectRaw('error_code, COUNT(*) as cnt')
            ->where('created_at', '>=', $startUtc)
            ->whereNotNull('error_code')
            ->groupBy('error_code')
            ->orderByDesc('cnt')
            ->limit(2)
            ->get();

        $footerNote = $topErrors->isNotEmpty()
            ? 'Error terbanyak: '.$topErrors->map(fn ($e) => "{$e->error_code} ({$e->cnt}x)")->implode(', ')
            : null;

        $items = [
            ['label' => 'Primary Sukses', 'count' => (int) ($agg->primary_ok ?? 0), 'ms' => (int) ($agg->primary_ms ?? 0), 'color' => '#035388'],
            ['label' => 'Fallback OK', 'count' => (int) ($agg->fallback_ok ?? 0), 'ms' => (int) ($agg->fallback_ms ?? 0), 'color' => '#eab308'],
            ['label' => 'Diblokir Filter', 'count' => (int) ($agg->blocked ?? 0), 'ms' => (int) ($agg->blocked_ms ?? 0), 'color' => '#f97316'],
            ['label' => 'Gagal', 'count' => (int) ($agg->failed ?? 0), 'ms' => (int) ($agg->failed_ms ?? 0), 'color' => '#dc2626'],
        ];

        $rows = [];
        foreach ($items as $item) {
            $pct = $total > 0 ? round(($item['count'] / $total) * 100, 1) : 0;

            $rows[] = [
                'label' => $item['label'],
                'count' => $item['count'],
                'pct' => $pct,
                'pctFormatted' => number_format($pct, 1, ',', '.').'%',
                'sub' => number_format($item['ms'], 0, ',', '.').' ms',
                'color' => $item['color'],
            ];
        }

        return [$rows, $footerNote];
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: ?string}
     */
    private function buildMoodRows(Carbon $startUtc, int $total): array
    {
        $rowsDb = TokenLog::query()
            ->selectRaw("
                COALESCE(NULLIF(TRIM(category), ''), 'Lainnya') as mood_label,
                COUNT(*) as cnt,
                SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as ok_cnt,
                COALESCE(ROUND(AVG(response_time_ms)), 0) as avg_ms
            ")
            ->where('created_at', '>=', $startUtc)
            ->groupBy('mood_label')
            ->orderByDesc('cnt')
            ->limit(5)
            ->get();

        $palette = ['#035388', '#059669', '#7c3aed', '#f97316', '#64748b'];
        $rows = [];

        foreach ($rowsDb->values() as $idx => $row) {
            $cnt = (int) $row->cnt;
            $ok = (int) $row->ok_cnt;
            $share = $total > 0 ? round(($cnt / $total) * 100, 1) : 0;
            $rate = $cnt > 0 ? round(($ok / $cnt) * 100, 0) : 0;

            $rows[] = [
                'label' => $row->mood_label,
                'count' => $cnt,
                'pct' => $share,
                'pctFormatted' => number_format($share, 1, ',', '.').'%',
                'sub' => "Sukses {$rate}% • ".number_format((int) $row->avg_ms, 0, ',', '.').' ms',
                'color' => $palette[$idx % count($palette)],
            ];
        }

        return [$rows, null];
    }

    /**
     * @return array{0: Carbon, 1: string}
     */
    private function resolveWindow(): array
    {
        $nowJakarta = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($this->filter === 'today') {
            return [$nowJakarta->copy()->utc(), 'Hari Ini'];
        }

        return [$nowJakarta->copy()->subDays(29)->utc(), '30 Hari Terakhir'];
    }
}
