@php
    $data = $this->getBreakdownData();

    $dotColor = $data['dotColor'] ?? '#035388';
    $title = $data['title'] ?? '';
    $leftSummary = $data['leftSummary'] ?? '';
    $badges = $data['badges'] ?? [];
    $alertBadge = $data['alertBadge'] ?? null;
    $filters = $data['filters'] ?? [];
    $rows = $data['rows'] ?? [];
    $total = (int) ($data['total'] ?? 0);
    $footerNote = $data['footerNote'] ?? null;
    $emptyMessage = $data['emptyMessage'] ?? 'Belum ada data untuk ditampilkan.';
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <div class="flex h-full flex-col overflow-hidden rounded-2xl border border-white/85 bg-white/75 shadow-sm backdrop-blur-xl">
        {{-- Row 1: Single-Line Clean Header & Segmented Filter Pill --}}
        <div class="flex items-center justify-between gap-3 border-b border-slate-100/90 px-5 py-3">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-block h-2 w-2 shrink-0 rounded-full ring-4 ring-slate-100" style="background-color: {{ $dotColor }};"></span>
                <h3 class="truncate text-xs font-extrabold tracking-wide text-[#0f172a] uppercase">{{ $title }}</h3>
                @if (filled($alertBadge))
                    <span class="inline-flex shrink-0 items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                        {{ $alertBadge }}
                    </span>
                @endif
            </div>

            @if ($filters !== [])
                <div class="inline-flex shrink-0 items-center rounded-xl border border-slate-200/80 bg-[#f1f5f9] p-1" role="group" aria-label="Filter {{ $title }}">
                    @foreach ($filters as $value => $label)
                        @php
                            $isActive = (string) $this->filter === (string) $value;
                        @endphp
                        <button
                            type="button"
                            wire:click="$set('filter', '{{ $value }}')"
                            @class([
                                'cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-bold transition-all duration-150',
                                'bg-white text-[#0f172a] shadow-xs ring-1 ring-slate-200/60' => $isActive,
                                'text-[#64748b] hover:text-[#0f172a]' => ! $isActive,
                            ])
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Row 2: Compact Telemetry Summary Strip --}}
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100/80 bg-slate-50/65 px-5 py-2">
            <span class="text-[11px] font-medium text-[#64748b] tabular-nums">{{ $leftSummary }}</span>

            <div class="flex flex-wrap items-center gap-1.5">
                @foreach ($badges as $badge)
                    <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-[11px] font-bold tabular-nums {{ $badge['class'] ?? 'border-slate-200 bg-white text-slate-700' }}">
                        {{ $badge['label'] }}
                    </span>
                @endforeach
            </div>
        </div>

        {{-- Row 3: Visual Stacked Proportion Bar + Sleek Progress Breakdown --}}
        <div class="flex flex-1 flex-col justify-between space-y-3.5 px-5 py-4">
            {{-- Multi-segment proportional distribution bar --}}
            <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-100 p-0.5 gap-0.5" aria-hidden="true">
                @if ($total > 0)
                    @foreach ($rows as $row)
                        @if (($row['count'] ?? 0) > 0)
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                style="width: {{ max(3, $row['pct'] ?? 0) }}%; background-color: {{ $row['color'] }};"
                                title="{{ $row['label'] }}: {{ $row['count'] }} ({{ $row['pctFormatted'] }})"
                            ></div>
                        @endif
                    @endforeach
                @endif
            </div>

            {{-- Sleek per-item breakdown rows --}}
            <div class="space-y-2.5">
                @forelse ($rows as $row)
                    <div class="group space-y-1">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $row['color'] }};"></span>
                                <span class="truncate font-semibold text-[#1e293b]">{{ $row['label'] }}</span>
                                @if (filled($row['sub'] ?? null))
                                    <span class="hidden truncate text-[11px] text-[#64748b] sm:inline">• {{ $row['sub'] }}</span>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center gap-2 tabular-nums">
                                <span class="font-bold text-[#0f172a]">{{ number_format((int) $row['count'], 0, ',', '.') }}</span>
                                <span class="w-12 text-right text-[11px] font-semibold text-[#64748b]">{{ $row['pctFormatted'] }}</span>
                            </div>
                        </div>

                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                style="width: {{ ($row['count'] ?? 0) > 0 ? max(4, min(100, $row['pct'] ?? 0)) : 0 }}%; background-color: {{ $row['color'] }};"
                            ></div>
                        </div>
                    </div>
                @empty
                    <div class="py-6 text-center text-xs text-[#64748b]">{{ $emptyMessage }}</div>
                @endforelse
            </div>

            @if (filled($footerNote))
                <div class="pt-1">
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200/80 bg-rose-50/80 px-2.5 py-1 text-[11px] font-semibold text-rose-800">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ $footerNote }}</span>
                    </span>
                </div>
            @endif
        </div>
    </div>
</x-filament-widgets::widget>
