<?php

namespace App\Filament\Pages;

use App\Enums\SourceTrigger;
use App\Models\TokenLog;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenService;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\Rule;
use UnitEnum;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected static string|UnitEnum|null $navigationGroup = 'OPERASIONAL';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 0;

    public bool $showGenerateModal = false;

    public string $newSourceTrigger = 'manual';

    public int $newMaxUses = 3;

    public ?int $newExpiresInDays = 1;

    public function getHeading(): string|Htmlable
    {
        return '';
    }

    public function hasRecentFailures(): bool
    {
        return TokenLog::query()
            ->whereIn('ai_status', ['failed', 'blocked_output'])
            ->where('created_at', '>=', now()->subDay())
            ->exists();
    }

    public function openGenerateModal(SiteSettingService $settingService): void
    {
        $this->resetValidation();
        $this->newSourceTrigger = SourceTrigger::Manual->value;
        $this->newMaxUses = $settingService->getDefaultTokenMaxUses();
        $defaultDays = $settingService->getDefaultTokenExpiresDays();
        $this->newExpiresInDays = $defaultDays > 0 ? $defaultDays : null;
        $this->showGenerateModal = true;
    }

    public function closeGenerateModal(): void
    {
        $this->showGenerateModal = false;
    }

    public function createManualToken(TokenService $tokenService): void
    {
        $this->validate([
            'newSourceTrigger' => ['required', Rule::in(array_map(static fn (SourceTrigger $c) => $c->value, SourceTrigger::cases()))],
            'newMaxUses' => ['required', 'integer', 'min:1', 'max:100'],
            'newExpiresInDays' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $expiresAt = $this->newExpiresInDays ? now()->addDays($this->newExpiresInDays) : null;

        $token = $tokenService->generate(
            maxUses: $this->newMaxUses,
            sourceTrigger: SourceTrigger::from($this->newSourceTrigger),
            expiresAt: $expiresAt,
            metadata: ['created_via' => 'dashboard_quick_action'],
            useDefaultExpiry: false,
        );

        $this->showGenerateModal = false;
        $this->dispatch('dashboard-tokens-updated');

        Notification::make()
            ->title("Token {$token->code} berhasil diterbitkan.")
            ->success()
            ->send();
    }
}
