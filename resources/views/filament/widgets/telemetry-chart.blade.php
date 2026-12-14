@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\ChartWidgetComponent;
    use Illuminate\Contracts\Support\Htmlable;

    $color = $this->getColor();
    $heading = $this->getHeading();
    $options = $this->getOptions();
    $type = $this->getType();
    $maxHeight = $this->getMaxHeight();
    $hasMaxHeight = filled($maxHeight) && $maxHeight !== '100%';
    $chartAttributes = (new FilamentComponentAttributeBag)
        ->color(ChartWidgetComponent::class, $color)
        ->class([
            'fi-wi-chart-frame',
            'fi-wi-chart-canvas-ctn',
            'fi-wi-chart-frame-no-aspect-ratio' => $hasMaxHeight,
        ]);

    $headerMeta = method_exists($this, 'getTelemetryHeaderMeta')
        ? $this->getTelemetryHeaderMeta()
        : [];

    $filters = $this->getFilters();
    $dotColor = $headerMeta['dotColor'] ?? '#035388';
    $title = $headerMeta['title'] ?? ($heading instanceof Htmlable ? strip_tags($heading->toHtml()) : (string) $heading);
    $subtitle = $headerMeta['subtitle'] ?? null;
    $summaryText = $headerMeta['summaryText'] ?? null;
    $summaryColor = $headerMeta['summaryColor'] ?? 'text-emerald-700';
    $rightTag = $headerMeta['rightTag'] ?? null;
    $alertBadge = $headerMeta['alertBadge'] ?? null;
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <div class="overflow-hidden rounded-2xl border border-white/85 bg-white/75 shadow-sm backdrop-blur-xl">
        {{-- Header Bar Ringkas & Informatif --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100/90 px-5 py-3.5">
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <span class="inline-block h-2 w-2 shrink-0 rounded-full ring-4 ring-slate-100" style="background-color: {{ $dotColor }};"></span>
                <h3 class="text-xs font-extrabold uppercase tracking-wide text-[#0f172a]">{{ $title }}</h3>
                @if (filled($subtitle))
                    <span class="text-xs font-medium text-[#64748b]">({{ $subtitle }})</span>
                @endif
                @if (filled($alertBadge))
                    <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                        {{ $alertBadge }}
                    </span>
                @endif
            </div>

            <div class="flex items-center gap-2.5 shrink-0">
                @if (filled($summaryText))
                    <span class="inline-flex items-center rounded-lg border border-emerald-200/70 bg-emerald-50/80 px-2.5 py-1 text-[11px] font-bold tabular-nums {{ $summaryColor }}">
                        {{ $summaryText }}
                    </span>
                @endif

                @if ($filters)
                    <div class="inline-flex items-center rounded-xl border border-slate-200/80 bg-[#f1f5f9] p-1" role="group" aria-label="Rentang waktu grafik">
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
                @elseif (filled($rightTag))
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200/70 bg-slate-50/90 px-2.5 py-1 text-[11px] font-semibold text-[#475569] tabular-nums">
                        <x-filament::icon icon="heroicon-o-signal" class="h-3.5 w-3.5 text-[#035388]" />
                        <span>{{ $rightTag }}</span>
                    </span>
                @endif
            </div>
        </div>

        {{-- Body Grafik --}}
        <div
            x-data="{ isLoading: true }"
            x-on:async-component-ready.stop="isLoading = false"
            x-bind:data-loading="isLoading"
            data-loading="true"
            class="fi-async-component px-4 pt-3 pb-3"
        >
            <div
                x-show="isLoading"
                role="status"
                aria-live="polite"
                class="h-[205px] animate-pulse rounded-xl bg-slate-100/70"
            >
                <span class="fi-sr-only">Memuat grafik...</span>
            </div>

            <div
                x-bind:inert="isLoading"
                x-bind:aria-hidden="isLoading"
                inert
                aria-hidden="true"
                class="fi-wi-chart-image fi-async-component-content"
                role="img"
                aria-label="{{ $title }}"
            >
                <div
                    x-load
                    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                    wire:ignore
                    data-chart-type="{{ $type }}"
                    x-data="chart({
                        cachedData: @js($this->getCachedData()),
                        options: @js($options),
                        type: @js($type),
                    })"
                    {{ $chartAttributes }}
                >
                    <canvas
                        x-ref="canvas"
                        aria-hidden="true"
                        @style([
                            'width: 100%',
                            ('max-height: ' . e($maxHeight)) => $hasMaxHeight,
                        ])
                    ></canvas>

                    <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                    <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                    <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                    <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                    <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                </div>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
