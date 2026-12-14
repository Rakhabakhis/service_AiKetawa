<?php

namespace App\Filament\Widgets;

use App\Enums\SourceTrigger;
use App\Models\Token;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class HourlyTrafficChart extends ChartWidget
{
    protected string $view = 'filament.widgets.telemetry-chart';

    protected ?string $heading = 'Token Terbit Per Jam';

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
        $todayStartUtc = Carbon::now('Asia/Jakarta')->startOfDay()->utc();

        $todayAgg = Token::query()
            ->selectRaw('COUNT(*) as total_tokens, COALESCE(SUM(max_uses), 0) as total_quota')
            ->where('created_at', '>=', $todayStartUtc)
            ->first();

        $todayTotal = number_format((int) ($todayAgg->total_tokens ?? 0), 0, ',', '.');
        $todayQuota = number_format((int) ($todayAgg->total_quota ?? 0), 0, ',', '.');

        return [
            'dotColor' => '#035388',
            'title' => 'TOKEN TERBIT PER JAM',
            'subtitle' => '3 Hari Terakhir',
            'rightTag' => "Hari ini: {$todayTotal} Token (+{$todayQuota} Kuota)",
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $todayJakarta = Carbon::now('Asia/Jakarta')->startOfDay();
        $startUtc = $todayJakarta->copy()->subDays(2)->utc();
        $todayStartUtc = $todayJakarta->copy()->utc();

        $rows = Token::query()
            ->selectRaw("
                TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') as day_key,
                EXTRACT(HOUR FROM created_at AT TIME ZONE 'Asia/Jakarta')::int as hour_num,
                COUNT(*) as total,
                COALESCE(SUM(max_uses), 0) as total_quota
            ")
            ->where('created_at', '>=', $startUtc)
            ->groupByRaw("TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD'), EXTRACT(HOUR FROM created_at AT TIME ZONE 'Asia/Jakarta')::int")
            ->get();

        $todaySources = Token::query()
            ->selectRaw("EXTRACT(HOUR FROM created_at AT TIME ZONE 'Asia/Jakarta')::int as hour_num, source_trigger, COUNT(*) as total")
            ->where('created_at', '>=', $todayStartUtc)
            ->groupByRaw("EXTRACT(HOUR FROM created_at AT TIME ZONE 'Asia/Jakarta')::int, source_trigger")
            ->get();

        $matrix = [];
        $quotaMatrix = [];
        foreach ($rows as $row) {
            $matrix[$row->day_key][(int) $row->hour_num] = (int) $row->total;
            $quotaMatrix[$row->day_key][(int) $row->hour_num] = (int) $row->total_quota;
        }

        $sourceLabelsByHour = [];
        $shortTriggerNames = [
            SourceTrigger::Manual->value => 'Manual',
            SourceTrigger::PaymentGateway->value => 'PG',
            SourceTrigger::Dcb->value => 'DCB',
            SourceTrigger::Promo->value => 'Promo',
            SourceTrigger::Registration->value => 'Reg',
        ];
        foreach ($todaySources as $srcRow) {
            $h = (int) $srcRow->hour_num;
            $triggerValue = $srcRow->source_trigger instanceof SourceTrigger
                ? $srcRow->source_trigger->value
                : (string) $srcRow->source_trigger;
            $shortName = $shortTriggerNames[$triggerValue] ?? $triggerValue;
            $sourceLabelsByHour[$h][] = "{$shortName}: {$srcRow->total}";
        }

        $hours = [];
        $todayHourMeta = [];
        $todayKey = $todayJakarta->format('Y-m-d');
        for ($h = 0; $h < 24; $h++) {
            $hours[] = sprintf('%02d:00', $h);
            $quota = $quotaMatrix[$todayKey][$h] ?? 0;
            $sourcesText = isset($sourceLabelsByHour[$h]) ? implode(' • ', $sourceLabelsByHour[$h]) : 'Belum ada token';
            $todayHourMeta[] = [
                'quota' => $quota,
                'sources' => $sourcesText,
            ];
        }

        $palette = [
            2 => ['border' => '#035388', 'bg' => 'rgba(3, 83, 136, 0.08)'],
            1 => ['border' => '#f97316', 'bg' => 'rgba(249, 115, 22, 0.06)'],
            0 => ['border' => '#059669', 'bg' => 'rgba(5, 150, 105, 0.09)'],
        ];

        $datasets = [];
        foreach ([2, 1, 0] as $offset) {
            $date = $todayJakarta->copy()->subDays($offset);
            $dayKey = $date->format('Y-m-d');
            $label = $date->locale('id')->translatedFormat('D, d/m');

            $series = [];
            for ($h = 0; $h < 24; $h++) {
                $series[] = $matrix[$dayKey][$h] ?? 0;
            }

            $dataset = [
                'label' => $label,
                'data' => $series,
                'borderColor' => $palette[$offset]['border'],
                'backgroundColor' => $palette[$offset]['bg'],
                'fill' => true,
                'tension' => 0.35,
                'borderWidth' => 2,
                'pointRadius' => 2.5,
                'pointHoverRadius' => 5,
                'pointBackgroundColor' => $palette[$offset]['border'],
            ];

            if ($offset === 0) {
                $dataset['hourMeta'] = $todayHourMeta;
            }

            $datasets[] = $dataset;
        }

        return [
            'datasets' => $datasets,
            'labels' => $hours,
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
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: true,
                    callbacks: {
                        title: (items) => items.length ? 'Pukul ' + items[0].label + ' WIB' : '',
                        label: (ctx) => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + ' token',
                        afterBody: (items) => {
                            const todayItem = items.find((item) => Array.isArray(item.dataset.hourMeta));
                            if (!todayItem) return [];
                            const meta = todayItem.dataset.hourMeta[todayItem.dataIndex];
                            if (!meta || (meta.quota === 0 && meta.sources === 'Belum ada token')) return [];
                            return [
                                'Kuota hari ini: +' + meta.quota + ' prompt',
                                'Sumber hari ini: ' + meta.sources,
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
                        autoSkip: false,
                        font: { size: 10 },
                        color: '#64748b',
                        callback: function(value, index) {
                            return index % 3 === 0 ? this.getLabelForValue(value) : '';
                        },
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
}
