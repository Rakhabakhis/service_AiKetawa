<?php

namespace App\Filament\Resources\AiApiKeys\Pages;

use App\Filament\Resources\AiApiKeys\AiApiKeyResource;
use App\Models\AiApiKey;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageAiApiKeys extends ManageRecords
{
    protected static string $resource = AiApiKeyResource::class;

    protected string $view = 'filament.resources.ai-api-keys.pages.manage-ai-api-keys';

    public string $filterSearch = '';

    public string $filterProvider = '';

    public string $filterStatus = '';

    public bool $fullWidthView = true;

    public function getHeader(): ?View
    {
        return view('filament.resources.ai-api-keys.partials.header');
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
        $this->filterSearch = '';
        $this->filterProvider = '';
        $this->filterStatus = '';
        $this->resetPage();
    }

    /**
     * @return array{count: int, active: int, cooldown: int, total_usage: int}
     */
    public function getKeyPoolSummary(): array
    {
        $baseQuery = (clone $this->getTableQuery())->reorder();

        $count = (clone $baseQuery)->count();
        $active = (clone $baseQuery)->where('is_active', true)->count();
        $cooldown = (clone $baseQuery)
            ->where('is_active', true)
            ->whereNotNull('cooldown_until')
            ->where('cooldown_until', '>', now())
            ->count();
        $totalUsage = (int) (clone $baseQuery)->sum('usage_count');

        return [
            'count' => $count,
            'active' => $active,
            'cooldown' => $cooldown,
            'total_usage' => $totalUsage,
        ];
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery() ?? AiApiKeyResource::getEloquentQuery();

        if (filled($this->filterSearch)) {
            $term = trim($this->filterSearch);
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('label', 'ilike', "%{$term}%")
                    ->orWhere('model', 'ilike', "%{$term}%")
                    ->orWhere('base_url', 'ilike', "%{$term}%");
            });
        }

        if (in_array($this->filterProvider, ['openai', 'gemini'], true)) {
            $query->where('provider', $this->filterProvider);
        }

        if ($this->filterStatus === 'active') {
            $query->where('is_active', true)
                ->where(function (Builder $sub): void {
                    $sub->whereNull('cooldown_until')->orWhere('cooldown_until', '<=', now());
                });
        } elseif ($this->filterStatus === 'cooldown') {
            $query->where('is_active', true)
                ->whereNotNull('cooldown_until')
                ->where('cooldown_until', '>', now());
        } elseif ($this->filterStatus === 'inactive') {
            $query->where('is_active', false);
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_csv')
                ->label('Export Metadata CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->streamCsvExport()),

            CreateAction::make()
                ->label('Tambah API Key')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah API Key AI'),
        ];
    }

    public function streamCsvExport(): StreamedResponse
    {
        $filename = 'aiketawa-ai-keys-metadata-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // Hanya mengekspor metadata & masked_key (API key asli tidak pernah diekspor).
            fputcsv($handle, [
                'Prioritas',
                'Provider',
                'Label',
                'Masked Key',
                'Base URL',
                'Model Aktif',
                'Jumlah Model Terimport',
                'Status',
                'Pemakaian',
                'Error Terakhir',
                'Cooldown Hingga (WIB)',
            ]);

            (clone $this->getTableQuery())
                ->orderBy('priority')
                ->chunk(200, function ($keys) use ($handle): void {
                    foreach ($keys as $key) {
                        /** @var AiApiKey $key */
                        $status = ! $key->is_active
                            ? 'Nonaktif'
                            : (($key->cooldown_until !== null && $key->cooldown_until->isFuture()) ? 'Cooldown' : 'Aktif');

                        fputcsv($handle, [
                            $key->priority,
                            $key->provider,
                            $key->label,
                            $key->masked_key,
                            $key->base_url ?? 'default',
                            $key->model ?? 'default .env',
                            is_array($key->available_models) ? count($key->available_models) : 0,
                            $status,
                            $key->usage_count,
                            $key->last_error_code ?? '',
                            $key->cooldown_until?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
