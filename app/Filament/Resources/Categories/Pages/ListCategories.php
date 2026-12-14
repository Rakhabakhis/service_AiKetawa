<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListCategories extends ListRecords
{
    protected static string $resource = CategoryResource::class;

    protected string $view = 'filament.resources.categories.pages.list-categories';

    public string $filterSearch = '';

    public string $filterJokeStatus = '';

    public bool $fullWidthView = true;

    public function getHeader(): ?View
    {
        return view('filament.resources.categories.partials.header');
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
        $this->filterJokeStatus = '';
        $this->resetPage();
    }

    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        parent::reorderTable($order, $draggedRecordKey);
        app(PublicContentCacheService::class)->invalidateCategories();
    }

    /**
     * @return array{count: int, with_jokes: int, total_jokes: int}
     */
    public function getCategorySummary(): array
    {
        $filteredIds = (clone $this->getTableQuery())->reorder()->pluck('id');
        $count = $filteredIds->count();
        $withJokes = $count > 0
            ? Category::query()->whereIn('id', $filteredIds)->has('staticJokes')->count()
            : 0;
        $totalJokes = $count > 0
            ? StaticJoke::query()->whereIn('category_id', $filteredIds)->count()
            : 0;

        return [
            'count' => $count,
            'with_jokes' => $withJokes,
            'total_jokes' => $totalJokes,
        ];
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery() ?? CategoryResource::getEloquentQuery();

        if (filled($this->filterSearch)) {
            $term = trim($this->filterSearch);
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('name', 'ilike', "%{$term}%")
                    ->orWhere('slug', 'ilike', "%{$term}%");
            });
        }

        if ($this->filterJokeStatus === 'has_jokes') {
            $query->has('staticJokes');
        } elseif ($this->filterJokeStatus === 'empty') {
            $query->doesntHave('staticJokes');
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

            CreateAction::make()
                ->label('Tambah Kategori')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function streamCsvExport(): StreamedResponse
    {
        $filename = 'aiketawa-categories-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Urutan',
                'Nama Kategori',
                'Slug',
                'Jumlah Jokes',
                'Diperbarui (WIB)',
            ]);

            (clone $this->getTableQuery())
                ->withCount('staticJokes')
                ->orderBy('sort_order')
                ->chunk(200, function ($categories) use ($handle): void {
                    foreach ($categories as $category) {
                        /** @var Category $category */
                        fputcsv($handle, [
                            $category->sort_order,
                            $category->name,
                            $category->slug,
                            $category->static_jokes_count,
                            $category->updated_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
