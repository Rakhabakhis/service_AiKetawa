<?php

namespace App\Filament\Resources\TokenLogs\Pages;

use App\Filament\Resources\TokenLogs\TokenLogResource;
use App\Models\TokenLog;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListTokenLogs extends ListRecords
{
    protected static string $resource = TokenLogResource::class;

    protected string $view = 'filament.resources.token-logs.pages.list-token-logs';

    public string $filterStartDate = '';

    public string $filterEndDate = '';

    public bool $allTime = true;

    public string $filterSearch = '';

    public string $filterProvider = '';

    public string $filterRouting = '';

    public string $filterStatus = '';

    public bool $fullWidthView = true;

    public function mount(): void
    {
        parent::mount();

        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');
        $this->filterStartDate = $today;
        $this->filterEndDate = $today;
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.token-logs.partials.header');
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return $this->fullWidthView ? Width::Full : Width::SevenExtraLarge;
    }

    public function toggleFullWidthView(): void
    {
        $this->fullWidthView = ! $this->fullWidthView;
    }

    public function applyListFilters(): void
    {
        $this->resetPage();
    }

    public function resetListFilters(): void
    {
        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');
        $this->filterStartDate = $today;
        $this->filterEndDate = $today;
        $this->allTime = true;
        $this->filterSearch = '';
        $this->filterProvider = '';
        $this->filterRouting = '';
        $this->filterStatus = '';
        $this->resetPage();
    }

    /**
     * @return array{count: int, success_rate: string, avg_ms: string, fallback_count: int}
     */
    public function getLogSummary(): array
    {
        $agg = (clone $this->getTableQuery())
            ->reorder()
            ->selectRaw("
                COUNT(*) as total_rows,
                SUM(CASE WHEN ai_status = 'success' THEN 1 ELSE 0 END) as success_cnt,
                SUM(CASE WHEN is_fallback THEN 1 ELSE 0 END) as fallback_cnt,
                COALESCE(ROUND(AVG(response_time_ms)), 0) as avg_ms
            ")
            ->first();

        $count = (int) ($agg->total_rows ?? 0);
        $success = (int) ($agg->success_cnt ?? 0);
        $fallback = (int) ($agg->fallback_cnt ?? 0);
        $avgMs = (int) ($agg->avg_ms ?? 0);
        $rate = $count > 0 ? round(($success / $count) * 100, 1) : 0.0;

        return [
            'count' => $count,
            'success_rate' => number_format($rate, 1, ',', '.').'%',
            'avg_ms' => number_format($avgMs, 0, ',', '.').' ms',
            'fallback_count' => $fallback,
        ];
    }

    protected function getTableQuery(): Builder
    {
        $query = (parent::getTableQuery() ?? TokenLogResource::getEloquentQuery())
            ->with('token:id,code');

        if (! $this->allTime) {
            if (filled($this->filterStartDate)) {
                $startUtc = Carbon::parse($this->filterStartDate, 'Asia/Jakarta')->startOfDay()->utc();
                $query->where('created_at', '>=', $startUtc);
            }

            if (filled($this->filterEndDate)) {
                $endUtc = Carbon::parse($this->filterEndDate, 'Asia/Jakarta')->endOfDay()->utc();
                $query->where('created_at', '<=', $endUtc);
            }
        }

        if (filled($this->filterSearch)) {
            $term = trim($this->filterSearch);
            $upper = strtoupper($term);
            $query->where(function (Builder $sub) use ($term, $upper): void {
                $sub->where('prompt_topic', 'ilike', "%{$term}%")
                    ->orWhere('error_code', 'ilike', "%{$term}%")
                    ->orWhere('category', 'ilike', "%{$term}%")
                    ->orWhereHas('token', fn (Builder $tok) => $tok->where('code', 'ilike', "%{$upper}%"));
            });
        }

        if (filled($this->filterProvider)) {
            $query->where('ai_provider', $this->filterProvider);
        }

        if ($this->filterRouting === 'primary') {
            $query->where('is_fallback', false);
        } elseif ($this->filterRouting === 'fallback') {
            $query->where('is_fallback', true);
        }

        if (filled($this->filterStatus)) {
            $query->where('ai_status', $this->filterStatus);
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_csv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->streamCsvExport()),
        ];
    }

    public function streamCsvExport(): StreamedResponse
    {
        $filename = 'aiketawa-ai-logs-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Waktu (WIB)',
                'Kode Token',
                'Mood/Kategori',
                'Topik Prompt',
                'Provider AI',
                'Routing',
                'Status',
                'Error Code',
                'Latency (ms)',
                'IP Address',
            ]);

            (clone $this->getTableQuery())
                ->orderByDesc('id')
                ->chunk(500, function ($logs) use ($handle): void {
                    foreach ($logs as $log) {
                        /** @var TokenLog $log */
                        fputcsv($handle, [
                            $log->created_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                            $log->token?->code ?? '',
                            $log->category ?? '',
                            $log->prompt_topic,
                            $log->ai_provider,
                            $log->is_fallback ? 'fallback' : 'primary',
                            $log->ai_status,
                            $log->error_code ?? '',
                            $log->response_time_ms,
                            $log->ip_address ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
