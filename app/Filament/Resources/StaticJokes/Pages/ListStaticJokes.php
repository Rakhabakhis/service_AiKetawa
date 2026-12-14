<?php

namespace App\Filament\Resources\StaticJokes\Pages;

use App\Filament\Resources\StaticJokes\StaticJokeResource;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\DailyStaticJokeGeneratorService;
use App\Services\Content\SiteSettingService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListStaticJokes extends ListRecords
{
    protected static string $resource = StaticJokeResource::class;

    protected string $view = 'filament.resources.static-jokes.pages.list-static-jokes';

    public string $filterSearch = '';

    public string $filterCategory = '';

    public string $filterSource = '';

    public string $filterAccess = '';

    public string $filterPublishState = '';

    public bool $fullWidthView = true;

    public function getHeader(): ?View
    {
        return view('filament.resources.static-jokes.partials.header');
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
        $this->filterCategory = '';
        $this->filterSource = '';
        $this->filterAccess = '';
        $this->filterPublishState = '';
        $this->resetPage();
    }

    /**
     * @return Collection<int, Category>
     */
    public function getCategoryOptions(): Collection
    {
        return Category::query()->orderBy('sort_order')->get(['id', 'name']);
    }

    /**
     * @return array{
     *     count: int,
     *     published: int,
     *     draft: int,
     *     ai_auto: int,
     *     publish_mode: string,
     *     featured_mode: string,
     *     auto_enabled: bool
     * }
     */
    public function getJokeSummary(): array
    {
        $baseQuery = (clone $this->getTableQuery())->reorder();

        $count = (clone $baseQuery)->count();
        $draft = (clone $baseQuery)->whereNull('published_at')->count();
        $published = (clone $baseQuery)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->count();
        $aiAuto = (clone $baseQuery)->where('source_type', 'ai_auto')->count();

        $settingService = app(SiteSettingService::class);

        return [
            'count' => $count,
            'published' => $published,
            'draft' => $draft,
            'ai_auto' => $aiAuto,
            'publish_mode' => $settingService->getAutoDailyJokesPublishMode(),
            'featured_mode' => $settingService->getAutoDailyJokesFeaturedMode(),
            'auto_enabled' => $settingService->isAutoDailyJokesEnabled(),
        ];
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery() ?? StaticJokeResource::getEloquentQuery();

        if (filled($this->filterSearch)) {
            $term = trim($this->filterSearch);
            $query->where(function (Builder $sub) use ($term): void {
                $sub->where('content', 'ilike', "%{$term}%")
                    ->orWhere('slug', 'ilike', "%{$term}%");
            });
        }

        if (filled($this->filterCategory) && is_numeric($this->filterCategory)) {
            $query->where('category_id', (int) $this->filterCategory);
        }

        if (in_array($this->filterSource, ['manual', 'ai_auto'], true)) {
            $query->where('source_type', $this->filterSource);
        }

        if (in_array($this->filterAccess, ['public', 'exclusive'], true)) {
            $query->where('access_level', $this->filterAccess);
        }

        if ($this->filterPublishState === 'published') {
            $query->whereNotNull('published_at')->where('published_at', '<=', now());
        } elseif ($this->filterPublishState === 'draft') {
            $query->whereNull('published_at');
        } elseif ($this->filterPublishState === 'scheduled') {
            $query->whereNotNull('published_at')->where('published_at', '>', now());
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_daily_now')
                ->label('Generate AI Hari Ini')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Generate 1 Konten AI per Kategori untuk Hari Ini?')
                ->modalDescription(function (SiteSettingService $settingService): string {
                    $publishLabel = $settingService->getAutoDailyJokesPublishMode() === 'draft_review'
                        ? 'Masuk Draft / Review Admin Dulu'
                        : 'Otomatis Tayang (Auto-Publish)';

                    $featuredLabel = match ($settingService->getAutoDailyJokesFeaturedMode()) {
                        'first_category' => 'Kategori Urutan Pertama',
                        'all_categories' => 'Semua Kategori',
                        'none' => 'Tidak Otomatis',
                        default => 'Rotasi 1 Kategori Harian',
                    };

                    return "Sistem akan membuat 1 jokes unik per kategori yang belum terisi hari ini dengan filter anti-duplikasi & anti-SARA/pornografi. Mode aktif: {$publishLabel} | Jokes Hari Ini: {$featuredLabel}.";
                })
                ->action(function (DailyStaticJokeGeneratorService $generator): void {
                    $result = $generator->generateForToday(ignoreDisabledSetting: true);

                    $notif = Notification::make()
                        ->title("Selesai: {$result['created']} dibuat, {$result['skipped']} dilewati, {$result['failed']} gagal.")
                        ->body(implode(' • ', array_slice($result['details'], 0, 5)));

                    if ($result['failed'] > 0 && $result['created'] === 0) {
                        $notif->warning();
                    } else {
                        $notif->success();
                    }

                    $notif->send();
                }),

            Action::make('export_csv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->streamCsvExport()),

            CreateAction::make()
                ->label('Tambah Joke')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }

    public function streamCsvExport(): StreamedResponse
    {
        $filename = 'aiketawa-static-jokes-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'ID',
                'Kategori',
                'Konten',
                'Sumber',
                'AI Provider',
                'Hak Akses',
                'Status Tayang',
                'Jokes Hari Ini',
                'Likes',
                'Jadwal Tayang (WIB)',
            ]);

            (clone $this->getTableQuery())
                ->with('category:id,name')
                ->orderByDesc('id')
                ->chunk(200, function ($jokes) use ($handle): void {
                    foreach ($jokes as $joke) {
                        /** @var StaticJoke $joke */
                        $status = $joke->published_at === null
                            ? 'Draft'
                            : ($joke->published_at->isFuture() ? 'Terjadwal' : 'Tayang');

                        fputcsv($handle, [
                            $joke->id,
                            $joke->category?->name ?? '',
                            $joke->content,
                            $joke->source_type,
                            $joke->ai_provider ?? '',
                            $joke->access_level->label(),
                            $status,
                            $joke->is_daily_featured ? 'Ya' : 'Tidak',
                            $joke->likes_count,
                            $joke->published_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
