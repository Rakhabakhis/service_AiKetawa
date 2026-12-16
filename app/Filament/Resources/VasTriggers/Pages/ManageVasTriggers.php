<?php

namespace App\Filament\Resources\VasTriggers\Pages;

use App\Filament\Resources\VasTriggers\VasTriggerResource;
use App\Models\VasTrigger;
use App\Services\Content\SiteSettingService;
use App\Services\Security\ExternalHttpsUrlValidator;
use App\Services\Vas\VasCallbackService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class ManageVasTriggers extends ManageRecords
{
    protected static string $resource = VasTriggerResource::class;

    protected string $view = 'filament.resources.vas-triggers.pages.manage-vas-triggers';

    public string $filterSearch = '';

    public string $filterEventType = '';

    public string $filterActionType = '';

    public string $filterStatus = '';

    public bool $fullWidthView = true;

    public function getHeader(): ?View
    {
        return view('filament.resources.vas-triggers.partials.header');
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
        $this->filterEventType = '';
        $this->filterActionType = '';
        $this->filterStatus = '';
        $this->resetPage();
    }

    /**
     * @return array{count: int, active: int, total_hits: int, magic_link_enabled: bool, has_secret: bool}
     */
    public function getSummary(): array
    {
        $baseQuery = (clone $this->getTableQuery())->reorder();
        $settingService = app(SiteSettingService::class);

        return [
            'count' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)->count(),
            'total_hits' => (int) (clone $baseQuery)->sum('hit_count'),
            'magic_link_enabled' => $settingService->isVasMagicLinkAutoLoginEnabled(),
            'has_secret' => $settingService->getVasWebhookSecret() !== '',
        ];
    }

    protected function getTableQuery(): Builder
    {
        $query = parent::getTableQuery() ?? VasTriggerResource::getEloquentQuery();

        if (filled($this->filterSearch)) {
            $term = trim($this->filterSearch);
            $upper = strtoupper($term);
            $query->where(function (Builder $sub) use ($term, $upper): void {
                $sub->where('trigger_code', 'ilike', "%{$upper}%")
                    ->orWhere('name', 'ilike', "%{$term}%");
            });
        }

        if (filled($this->filterEventType)) {
            $query->where('event_type', $this->filterEventType);
        }

        if (filled($this->filterActionType)) {
            $query->where('action_type', $this->filterActionType);
        }

        if ($this->filterStatus === 'active') {
            $query->where('is_active', true);
        } elseif ($this->filterStatus === 'inactive') {
            $query->where('is_active', false);
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test_outbound_callback')
                ->label('Tes Koneksi VAS')
                ->icon(Heroicon::OutlinedBolt)
                ->color('info')
                ->modalHeading('Tes Koneksi Outbound ke Dashboard VAS')
                ->modalDescription('Mengirim payload ping bertanda tangan HMAC-SHA256 ke endpoint Callback Dashboard VAS Anda untuk memastikan konektivitas 2 arah.')
                ->modalSubmitActionLabel('Kirim Ping Sekarang')
                ->schema([
                    TextInput::make('callback_url')
                        ->label('Callback URL Dashboard VAS (HTTPS)')
                        ->url()
                        ->required()
                        ->default(fn (SiteSettingService $settingService): ?string => $settingService->getVasCallbackUrl())
                        ->placeholder('https://vas-dashboard.domainanda.com/api/aiketawa/callback')
                        ->helperText('Otomatis terisi dari Pengaturan Sistem & AI jika sudah disimpan. Akan mengirim header X-Webhook-Signature & X-AiKetawa-Event: vas.ping.')
                        ->rules([ExternalHttpsUrlValidator::filamentRule('Callback URL VAS')]),
                ])
                ->action(function (array $data, VasCallbackService $callbackService): void {
                    $result = $callbackService->sendTestPing((string) $data['callback_url']);

                    if ($result['success']) {
                        $body = "HTTP {$result['status_code']} ({$result['latency_ms']} ms)";
                        if (filled($result['response_preview'])) {
                            $body .= ' • Respon: ' . $result['response_preview'];
                        }

                        Notification::make()
                            ->title('Koneksi ke Dashboard VAS berhasil!')
                            ->body($body)
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Tes koneksi ke Dashboard VAS gagal')
                        ->body((string) ($result['error'] ?? 'Unknown error') . ($result['latency_ms'] ? " ({$result['latency_ms']} ms)" : ''))
                        ->danger()
                        ->send();
                }),

            Action::make('api_guide')
                ->label('Panduan Endpoint & HMAC')
                ->icon(Heroicon::OutlinedCodeBracket)
                ->color('gray')
                ->modalHeading('Panduan Koneksi API Dashboard VAS')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(fn (): View => view('filament.resources.vas-triggers.partials.api-guide-modal', [
                    'endpointUrl' => url('/api/vas/trigger'),
                    'pingUrl' => url('/api/vas/ping'),
                    'hasSecret' => app(SiteSettingService::class)->getVasWebhookSecret() !== '',
                    'callbackUrl' => app(SiteSettingService::class)->getVasCallbackUrl(),
                ])),

            CreateAction::make()
                ->label('Tambah Mapping Trigger')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Mapping Trigger VAS'),
        ];
    }
}
