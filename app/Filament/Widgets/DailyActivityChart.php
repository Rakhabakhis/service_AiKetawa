<?php

namespace App\Filament\Widgets;

use App\Models\Token;
use App\Models\TokenLog;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class DailyActivityChart extends ChartWidget
{
    protected string $view = 'filament.widgets.telemetry-chart';

    public ?string $filter = '30';

    protected ?string $heading = 'Pemakaian AI Harian';

    protected ?string $maxHeight = '205px';

    protected static bool $isDiscovered = false;

    #[On('dashboard-tokens-updated')]
    public function refreshChart(): void
    {
        $this->cachedData = null;
        $this->updateChartData();
    }

    /**
     * @return array<string, string>
     */
    public function getTelemetryHeaderMeta(): array
    {
        [$startJakarta, , $subtitle] = $this->resolveWindow();

        $successRequests = TokenLog::query()
            ->where('created_at', '>=', $startJakarta->copy()->utc())
            ->where('ai_status', 'success')
            ->count();

        $formattedSuccess = number_format($successRequests, 0, ',', '.');

        return [
            'dotColor' => '#059669',
            'title' => 'PEMAKAIAN AI HARIAN',
            'subtitle' => $subtitle,
            'summaryText' => "Total: {$formattedSuccess} Sukses",
            'summaryColor' => 'text-[#059669]',
        ];
    }

    protected function getFilters(): ?array
    {
        return [
            '30' => '30 Hari',
            'month' => 'Bulan Ini',
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        [$startJakarta, $endJakarta] = $this->resolveWindow();
        $startUtc = $startJakarta->copy()->utc();

        $logRows = TokenLog::query()
            ->selectRaw("
                DATE(created_at AT TIME ZONE 'Asia/Jakarta') as day_key,
                COUNT(*) as total_requests,
                SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as success_count,
                SUM(CASE WHEN ai_status != 'success' THEN 1 ELSE 0 END) as non_success_count,
                SUM(CASE WHEN is_fallback THEN 1 ELSE 0 END) as fallback_count,
                COALESCE(ROUND(AVG(response_time_ms)), 0) as avg_latency
            ")
            ->where('created_at', '>=', $startUtc)
            ->groupBy('day_key')
            ->get()
            ->keyBy('day_key');

        $tokenRows = Token::query()
            ->selectRaw("
                DATE(created_at AT TIME ZONE 'Asia/Jakarta') as day_key,
                COUNT(*) as total_tokens,
                COALESCE(SUM(max_uses), 0) as total_quota
            ")
            ->where('created_at', '>=', $startUtc)
            ->groupBy('day_key')
            ->get()
            ->keyBy('day_key');

        $labels = [];
        $successSeries = [];
        $meta = [];

        $cursor = $startJakarta->copy();
        while ($cursor->lte($endJakarta)) {
            $key = $cursor->format('Y-m-d');
            $row = $logRows->get($key);
            $tok = $tokenRows->get($key);

            $totalRequests = (int) ($row->total_requests ?? 0);
            $successCount = (int) ($row->success_count ?? 0);
            $nonSuccessCount = (int) ($row->non_success_count ?? 0);
            $fallbackCount = (int) ($row->fallback_count ?? 0);
            $avgLatency = (int) ($row->avg_latency ?? 0);
            $tokenCount = (int) ($tok->total_tokens ?? 0);
            $tokenQuota = (int) ($tok->total_quota ?? 0);
            $successRate = $totalRequests > 0 ? round(($successCount / $totalRequests) * 100, 1) : 0;

            $labels[] = $cursor->format('d/m');
            $successSeries[] = $successCount;
            $meta[] = [
                'fullDate' => $cursor->locale('id')->translatedFormat('d M Y'),
                'requests' => $totalRequests,
                'success' => $successCount,
                'failed' => $nonSuccessCount,
                'fallback' => $fallbackCount,
                'tokens' => $tokenCount,
                'quota' => $tokenQuota,
                'avgMs' => number_format($avgLatency, 0, ',', '.'),
                'rate' => number_format($successRate, 1, ',', '.').'%',
            ];

            $cursor->addDay();
        }

        return [
            'datasets' => [
                [
                    'label' => 'Prompt AI Sukses / Hari',
                    'data' => $successSeries,
                    'meta' => $meta,
                    'borderColor' => '#059669',
                    'backgroundColor' => 'rgba(5, 150, 105, 0.09)',
                    'fill' => true,
                    'tension' => 0.35,
                    'borderWidth' => 2,
                    'pointRadius' => 2.5,
                    'pointHoverRadius' => 6,
                    'pointBackgroundColor' => '#059669',
                    'pointHoverBackgroundColor' => '#059669',
                    'pointHoverBorderColor' => '#ffffff',
                    'pointHoverBorderWidth' => 2,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array|RawJs|null
    {
        return RawJs::make(<<<'JS'
        {
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        boxWidth: 10,
                        boxHeight: 10,
                        padding: 14,
                        font: {
                            size: 11,
                            weight: '600',
                        },
                        color: '#334155',
                    },
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleColor: '#f8fafc',
                    titleFont: { size: 12, weight: '700' },
                    bodyColor: '#cbd5e1',
                    bodyFont: { size: 11 },
                    padding: 12,
                    cornerRadius: 8,
                    displayColors: true,
                    callbacks: {
                        title: (items) => {
                            if (!items.length) return '';
                            const item = items[0];
                            const meta = item.dataset.meta?.[item.dataIndex];
                            return meta?.fullDate ?? item.label;
                        },
                        label: (ctx) => {
                            const meta = ctx.dataset.meta?.[ctx.dataIndex];
                            if (!meta) return ' ' + ctx.parsed.y + ' sukses';
                            return ' AI Sukses: ' + meta.success + ' (dari ' + meta.requests + ' percobaan • ' + meta.failed + ' gagal)';
                        },
                        afterLabel: (ctx) => {
                            const meta = ctx.dataset.meta?.[ctx.dataIndex];
                            if (!meta) return [];
                            return [
                                'Success Rate: ' + meta.rate + ' • Avg Latency: ' + meta.avgMs + ' ms',
                                'Token Terbit: ' + meta.tokens + ' token (+' + meta.quota + ' kuota) • Fallback: ' + meta.fallback,
                            ];
                        },
                    },
                },
            },
            scales: {
                x: {
                    grid: {
                        color: 'rgba(148, 163, 184, 0.14)',
                    },
                    ticks: {
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: 10,
                        font: { size: 10 },
                        color: '#64748b',
                    },
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(148, 163, 184, 0.16)',
                    },
                    ticks: {
                        precision: 0,
                        font: { size: 10 },
                        color: '#64748b',
                    },
                },
            },
        }
        JS);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveWindow(): array
    {
        $nowJakarta = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($this->filter === 'month') {
            return [$nowJakarta->copy()->startOfMonth(), $nowJakarta, 'Bulan Ini'];
        }

        return [$nowJakarta->copy()->subDays(29), $nowJakarta, '30 Hari Terakhir'];
    }
}
