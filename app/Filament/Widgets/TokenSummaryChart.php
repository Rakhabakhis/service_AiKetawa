<?php

namespace App\Filament\Widgets;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Models\Token;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class TokenSummaryChart extends Widget
{
    protected string $view = 'filament.widgets.telemetry-breakdown';

    public ?string $filter = 'status';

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
        $totals = Token::query()
            ->selectRaw('COUNT(*) as total_tokens, COALESCE(SUM(max_uses), 0) as total_quota, COALESCE(SUM(used_count), 0) as total_used')
            ->first();

        $activeLeft = (int) (Token::query()
            ->where('status', TokenStatus::Active)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->selectRaw('COALESCE(SUM(max_uses - used_count), 0) as sisa')
            ->value('sisa') ?? 0);

        $monthStartUtc = Carbon::now('Asia/Jakarta')->startOfMonth()->utc();
        $monthlyNew = Token::query()->where('created_at', '>=', $monthStartUtc)->count();

        $totalTokens = (int) ($totals->total_tokens ?? 0);
        $totalQuota = (int) ($totals->total_quota ?? 0);
        $totalUsed = (int) ($totals->total_used ?? 0);
        $redemptionRate = $totalQuota > 0 ? round(($totalUsed / $totalQuota) * 100, 1) : 0;

        $formattedTokens = number_format($totalTokens, 0, ',', '.');
        $formattedMonthly = number_format($monthlyNew, 0, ',', '.');
        $formattedRate = number_format($redemptionRate, 1, ',', '.');
        $formattedLeft = number_format($activeLeft, 0, ',', '.');

        $rows = $this->filter === 'source'
            ? $this->buildSourceRows($totalTokens)
            : $this->buildStatusRows($totalTokens);

        return [
            'dotColor' => '#035388',
            'title' => 'STATUS & KUOTA TOKEN',
            'leftSummary' => "Total {$formattedTokens} token (+{$formattedMonthly} bln ini)",
            'badges' => [
                [
                    'label' => "Redemption {$formattedRate}%",
                    'class' => 'border-sky-200/80 bg-sky-50/90 text-[#035388]',
                ],
                [
                    'label' => "Sisa {$formattedLeft} kuota",
                    'class' => 'border-emerald-200/80 bg-emerald-50/90 text-emerald-800',
                ],
            ],
            'filters' => [
                'status' => 'Status',
                'source' => 'Sumber',
            ],
            'rows' => $rows,
            'total' => $totalTokens,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildStatusRows(int $totalTokens): array
    {
        $now = now();

        $activeAgg = Token::query()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(used_count), 0) as used_q, COALESCE(SUM(max_uses), 0) as max_q')
            ->where('status', TokenStatus::Active)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->first();

        $exhaustedAgg = Token::query()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(used_count), 0) as used_q, COALESCE(SUM(max_uses), 0) as max_q')
            ->where('status', TokenStatus::Exhausted)
            ->first();

        $expiredAgg = Token::query()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(used_count), 0) as used_q, COALESCE(SUM(max_uses), 0) as max_q')
            ->where(function ($q) use ($now): void {
                $q->where('status', TokenStatus::Expired)
                    ->orWhere(fn ($sub) => $sub
                        ->where('status', TokenStatus::Active)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', $now));
            })
            ->first();

        $revokedAgg = Token::query()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(used_count), 0) as used_q, COALESCE(SUM(max_uses), 0) as max_q')
            ->where('status', TokenStatus::Revoked)
            ->first();

        $items = [
            ['label' => 'Aktif', 'agg' => $activeAgg, 'color' => '#059669'],
            ['label' => 'Habis (Exhausted)', 'agg' => $exhaustedAgg, 'color' => '#64748b'],
            ['label' => 'Kedaluwarsa', 'agg' => $expiredAgg, 'color' => '#eab308'],
            ['label' => 'Dicabut (Revoked)', 'agg' => $revokedAgg, 'color' => '#dc2626'],
        ];

        $rows = [];
        foreach ($items as $item) {
            $cnt = (int) ($item['agg']->cnt ?? 0);
            $used = (int) ($item['agg']->used_q ?? 0);
            $max = (int) ($item['agg']->max_q ?? 0);
            $pct = $totalTokens > 0 ? round(($cnt / $totalTokens) * 100, 1) : 0;

            $rows[] = [
                'label' => $item['label'],
                'count' => $cnt,
                'pct' => $pct,
                'pctFormatted' => number_format($pct, 1, ',', '.').'%',
                'sub' => "{$used}/{$max} kuota",
                'color' => $item['color'],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSourceRows(int $totalTokens): array
    {
        $rowsDb = Token::query()
            ->selectRaw('source_trigger, COUNT(*) as cnt, COALESCE(SUM(used_count), 0) as used_q, COALESCE(SUM(max_uses), 0) as max_q')
            ->groupBy('source_trigger')
            ->get()
            ->keyBy(fn (Token $t) => $t->source_trigger->value);

        $shortNames = [
            SourceTrigger::Manual->value => 'Manual Admin',
            SourceTrigger::PaymentGateway->value => 'Payment Gateway',
            SourceTrigger::Dcb->value => 'DCB Pulsa',
            SourceTrigger::Promo->value => 'Klaim Promo',
            SourceTrigger::Registration->value => 'Registrasi',
        ];

        $palette = [
            SourceTrigger::Manual->value => '#035388',
            SourceTrigger::PaymentGateway->value => '#7c3aed',
            SourceTrigger::Dcb->value => '#dc2626',
            SourceTrigger::Promo->value => '#eab308',
            SourceTrigger::Registration->value => '#059669',
        ];

        $rows = [];
        foreach (SourceTrigger::cases() as $trigger) {
            $row = $rowsDb->get($trigger->value);
            $cnt = (int) ($row->cnt ?? 0);
            $used = (int) ($row->used_q ?? 0);
            $max = (int) ($row->max_q ?? 0);
            $pct = $totalTokens > 0 ? round(($cnt / $totalTokens) * 100, 1) : 0;
            $redemption = $max > 0 ? round(($used / $max) * 100, 1) : 0;

            $rows[] = [
                'label' => $shortNames[$trigger->value] ?? $trigger->label(),
                'count' => $cnt,
                'pct' => $pct,
                'pctFormatted' => number_format($pct, 1, ',', '.').'%',
                'sub' => "Redemption ".number_format($redemption, 0, ',', '.')."% ({$used}/{$max})",
                'color' => $palette[$trigger->value] ?? '#035388',
            ];
        }

        return $rows;
    }
}
