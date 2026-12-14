@php
    $imgOpacityPercent = max(0, min(100, (int) ($this->data['hero_image_opacity'] ?? 35)));
    $overlayPercent = max(0, min(95, (int) ($this->data['hero_overlay_opacity'] ?? 75)));
    $imgOpacityCss = number_format($imgOpacityPercent / 100, 2, '.', '');
    $overlayStartAlpha = number_format($overlayPercent / 100, 2, '.', '');
    $overlayMidAlpha = number_format(max(0, ($overlayPercent - 10) / 100), 2, '.', '');
    $overlayEndAlpha = number_format(min(0.98, ($overlayPercent + 8) / 100), 2, '.', '');

    $previewTitle = trim((string) ($this->data['hero_title'] ?? '')) ?: \App\Filament\Pages\HomepageSettingsPage::DEFAULT_HERO_TITLE;
    $previewSubtitle = trim((string) ($this->data['hero_subtitle'] ?? '')) ?: \App\Filament\Pages\HomepageSettingsPage::DEFAULT_HERO_SUBTITLE;
    $previewPlaceholder = trim((string) ($this->data['hero_prompt_placeholder'] ?? '')) ?: \App\Filament\Pages\HomepageSettingsPage::DEFAULT_HERO_PLACEHOLDER;
@endphp

<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        {{-- Live Preview Keterbacaan Hero --}}
        <div class="fi-section rounded-2xl p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-[#131b2e]">Pratinjau Hero &amp; Keterbacaan</h3>
                    <p class="text-xs text-[#444651]">Preview langsung kontras teks putih di atas gambar latar sesuai pengaturan opacity.</p>
                </div>
                <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-700 tabular-nums">
                    Gambar {{ $imgOpacityPercent }}% • Overlay {{ $overlayPercent }}%
                </span>
            </div>

            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#1e3a8a] via-[#00236f] to-[#4059aa] px-6 py-7 text-white shadow-md">
                <img
                    src="{{ $this->getPreviewImageUrl() }}"
                    alt="Pratinjau Latar Hero"
                    class="pointer-events-none absolute inset-0 z-0 h-full w-full object-cover"
                    style="opacity: {{ $imgOpacityCss }};"
                >
                <div
                    class="pointer-events-none absolute inset-0 z-0"
                    style="background: linear-gradient(135deg, rgba(0, 35, 111, {{ $overlayStartAlpha }}) 0%, rgba(30, 58, 138, {{ $overlayMidAlpha }}) 50%, rgba(0, 35, 111, {{ $overlayEndAlpha }}) 100%);"
                ></div>

                <div class="relative z-10 max-w-xl space-y-3">
                    <h4 class="text-2xl font-extrabold leading-tight text-white">{{ $previewTitle }}</h4>
                    <p class="text-sm leading-relaxed text-[#dce1ff]">{{ $previewSubtitle }}</p>
                    <div class="flex items-center justify-between rounded-full bg-white px-4 py-2 text-xs text-slate-400 shadow-sm max-w-md">
                        <span class="truncate">{{ $previewPlaceholder }}</span>
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#1e3a8a] text-white">&rarr;</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <x-filament::button type="submit">
                Simpan Pengaturan Homepage
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
