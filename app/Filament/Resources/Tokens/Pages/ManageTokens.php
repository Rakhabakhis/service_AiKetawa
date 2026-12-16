<?php

namespace App\Filament\Resources\Tokens\Pages;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Filament\Resources\Tokens\TokenResource;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenMatrixService;
use App\Services\Token\TokenService;
use App\Services\Vas\VasTriggerService;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageTokens extends ManageRecords
{
    protected static string $resource = TokenResource::class;

    protected string $view = 'filament.resources.tokens.pages.manage-tokens';

    public string $viewMode = 'list';

    // Mode Daftar Token (Ledger Inline Filter Bar)
    public string $filterStartDate = '';

    public string $filterEndDate = '';

    public bool $allTime = true;

    public string $filterSearch = '';

    public string $filterSource = '';

    public string $filterStatus = '';

    public bool $fullWidthView = true;

    // Mode Matriks Rekap
    public string $matrixGranularity = 'daily';

    public string $matrixFromDate = '';

    public string $matrixToDate = '';

    public function mount(): void
    {
        parent::mount();

        $today = Carbon::now('Asia/Jakarta')->format('Y-m-d');
        $this->filterStartDate = $today;
        $this->filterEndDate = $today;
        $this->matrixFromDate = Carbon::now('Asia/Jakarta')->subDays(13)->format('Y-m-d');
        $this->matrixToDate = $today;
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.tokens.partials.header');
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return $this->fullWidthView ? Width::Full : Width::SevenExtraLarge;
    }

    public function setViewMode(string $mode): void
    {
        $this->viewMode = in_array($mode, ['list', 'matrix'], true) ? $mode : 'list';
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
        $this->filterSource = '';
        $this->filterStatus = '';
        $this->resetPage();
    }

    public function setMatrixGranularity(string $granularity): void
    {
        if (in_array($granularity, ['hourly', 'daily', 'monthly'], true)) {
            $this->matrixGranularity = $granularity;
        }
    }

    public function applyMatrixFilters(): void
    {
        // Trigger Livewire re-render with updated matrixFromDate / matrixToDate
    }

    public function refreshMatrix(): void
    {
        // Trigger Livewire re-render
    }

    public function getFilteredRowCount(): int
    {
        return (clone $this->getTableQuery())->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function getMatrixReport(): array
    {
        return app(TokenMatrixService::class)->build(
            granularity: $this->matrixGranularity,
            fromDate: $this->matrixFromDate,
            toDate: $this->matrixToDate,
        );
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery() ?? TokenResource::getEloquentQuery();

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
            $subscriber = app(VasTriggerService::class)->normalizeSubscriberIdentity($term);

            $query->where(function (Builder $sub) use ($term, $upper, $subscriber): void {
                $sub->where('code', 'ilike', "%{$upper}%")
                    ->orWhere('reference_id', 'ilike', "%{$term}%")
                    ->orWhere('vas_trigger_code', 'ilike', "%{$upper}%")
                    ->orWhere('subscriber_label', 'ilike', "%{$term}%");

                if ($subscriber !== null) {
                    $sub->orWhere('subscriber_hash', $subscriber['hash']);
                }
            });
        }

        if (filled($this->filterSource)) {
            $query->where('source_trigger', $this->filterSource);
        }

        if (filled($this->filterStatus)) {
            match ($this->filterStatus) {
                TokenStatus::Active->value => $query
                    ->where('status', TokenStatus::Active)
                    ->where(fn (Builder $sub) => $sub->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                TokenStatus::Exhausted->value => $query
                    ->where('status', TokenStatus::Exhausted)
                    ->where(fn (Builder $sub) => $sub->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                TokenStatus::Expired->value => $query->where(function (Builder $sub): void {
                    $sub->where('status', TokenStatus::Expired)
                        ->orWhere(fn (Builder $inner) => $inner
                            ->where('status', '!=', TokenStatus::Revoked->value)
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now()));
                }),
                TokenStatus::Revoked->value => $query->where('status', TokenStatus::Revoked),
                default => null,
            };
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

            Action::make('generate_manual')
                ->label('Generate Token Manual')
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->schema([
                    TextInput::make('quantity')
                        ->label('Jumlah Token')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(50)
                        ->default(1)
                        ->required(),
                    TextInput::make('max_uses')
                        ->label('Kuota AI per Token')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(fn (SiteSettingService $settingService): int => $settingService->getDefaultTokenMaxUses())
                        ->required(),
                    DateTimePicker::make('expires_at')
                        ->label('Kedaluwarsa (Default 1 Hari, Opsional)')
                        ->timezone('Asia/Jakarta')
                        ->default(function (SiteSettingService $settingService): ?Carbon {
                            $days = $settingService->getDefaultTokenExpiresDays();

                            return $days > 0 ? now('Asia/Jakarta')->addDays($days) : null;
                        })
                        ->helperText('Otomatis terisi sesuai Default Masa Berlaku di Pengaturan Sistem (kosongkan jika tanpa batas waktu).')
                        ->nullable(),
                    Textarea::make('note')
                        ->label('Catatan (Opsional)')
                        ->maxLength(200),
                ])
                ->action(function (array $data, TokenService $tokenService): void {
                    $qty = max(1, min(50, (int) $data['quantity']));
                    $maxUses = (int) $data['max_uses'];
                    $expiresAt = ! empty($data['expires_at'])
                        ? Carbon::parse($data['expires_at'], 'Asia/Jakarta')
                        : null;
                    $metadata = ! empty($data['note']) ? ['note' => $data['note']] : null;

                    $codes = [];
                    for ($i = 0; $i < $qty; $i++) {
                        $codes[] = $tokenService->generate(
                            maxUses: $maxUses,
                            sourceTrigger: SourceTrigger::Manual,
                            expiresAt: $expiresAt,
                            metadata: $metadata,
                            useDefaultExpiry: false,
                        )->code;
                    }

                    $preview = $qty === 1
                        ? "Token dibuat: {$codes[0]}"
                        : "{$qty} token baru berhasil dibuat.";

                    Notification::make()
                        ->title($preview)
                        ->success()
                        ->send();
                }),
        ];
    }

    public function streamCsvExport(): StreamedResponse
    {
        $filename = 'aiketawa-tokens-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Kode Token',
                'Status',
                'Terpakai',
                'Maks Kuota',
                'Sumber Trigger',
                'Trigger VAS',
                'Subscriber',
                'Reference ID',
                'Kedaluwarsa',
                'Terakhir Dipakai',
                'Dibuat',
            ]);

            (clone $this->getTableQuery())
                ->orderByDesc('id')
                ->chunk(500, function ($tokens) use ($handle): void {
                    foreach ($tokens as $token) {
                        fputcsv($handle, [
                            $token->code,
                            $token->status->value,
                            $token->used_count,
                            $token->max_uses,
                            $token->source_trigger->value,
                            $token->vas_trigger_code ?? '',
                            $token->subscriber_label ?? '',
                            $token->reference_id ?? '',
                            $token->expires_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                            $token->last_used_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                            $token->created_at?->timezone('Asia/Jakarta')->toIso8601String() ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
