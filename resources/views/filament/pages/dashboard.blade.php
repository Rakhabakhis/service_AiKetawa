@php
    use App\Filament\Resources\TokenLogs\TokenLogResource;

    $hasRecentFailures = $this->hasRecentFailures();
    $adminUser = auth()->user();
    $adminInitials = strtoupper(mb_substr((string) ($adminUser?->name ?? 'AK'), 0, 2));
    $todayLabel = now('Asia/Jakarta')->locale('id')->translatedFormat('l, d M Y');
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Page Header --}}
        <header class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#131b2e] md:text-[28px] md:leading-[36px]">
                    Selamat datang, {{ $adminUser?->name ?? 'Admin' }}! 👋
                </h1>
                <div class="flex items-center gap-2 text-sm text-[#444651]">
                    <x-filament::icon icon="heroicon-o-calendar" class="h-4 w-4 text-[#00236f]" />
                    <span>{{ $todayLabel }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    wire:click="openGenerateModal"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#850024] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#5c0016] active:scale-95"
                >
                    <span>+ Generate Token Manual</span>
                </button>

                <a
                    href="{{ TokenLogResource::getUrl('index') }}"
                    aria-label="Log & Notifikasi AI"
                    class="relative flex h-10 w-10 items-center justify-center rounded-full border border-white/80 bg-white/70 text-[#444651] shadow-sm backdrop-blur-xl transition hover:bg-white/90 hover:text-[#00236f]"
                >
                    <x-filament::icon icon="heroicon-o-bell" class="h-5 w-5" />
                    @if ($hasRecentFailures)
                        <span class="absolute top-2.5 right-2.5 h-2 w-2 rounded-full bg-[#850024] ring-2 ring-white"></span>
                    @endif
                </a>

                <a
                    href="{{ filament()->getProfileUrl() }}"
                    class="flex items-center gap-2.5 rounded-full border border-white/80 bg-white/70 py-1.5 pr-3.5 pl-1.5 shadow-sm backdrop-blur-xl transition hover:bg-white/90"
                >
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#eaedff] text-xs font-extrabold text-[#00236f]">
                        {{ $adminInitials }}
                    </div>
                    <div class="leading-tight">
                        <p class="text-xs font-bold text-[#131b2e]">{{ $adminUser?->name ?? 'Admin' }}</p>
                        <p class="text-[11px] text-[#444651]">Super Admin</p>
                    </div>
                </a>
            </div>
        </header>

        {{-- Grafik Analitik Token & Aktivitas AI (Baris 1: Traffic & Tren) --}}
        <section aria-label="Grafik Traffic dan Pemakaian AI" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <div>
                @livewire(\App\Filament\Widgets\HourlyTrafficChart::class)
            </div>
            <div>
                @livewire(\App\Filament\Widgets\DailyActivityChart::class)
            </div>
        </section>

        {{-- Grafik Analitik Token & Performa AI (Baris 2: Status Token & Routing) --}}
        <section aria-label="Grafik Status Token dan Performa AI" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <div>
                @livewire(\App\Filament\Widgets\TokenSummaryChart::class)
            </div>
            <div>
                @livewire(\App\Filament\Widgets\AiProviderPerformanceChart::class)
            </div>
        </section>
    </div>

    {{-- Modal: Generate Token Manual --}}
    @if ($showGenerateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-[#131b2e]/40 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md space-y-5 rounded-2xl border border-white/80 bg-white/90 p-6 shadow-xl backdrop-blur-xl">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold text-[#131b2e]">Generate Token Manual</h3>
                    <button
                        type="button"
                        wire:click="closeGenerateModal"
                        class="rounded-md p-1 text-[#444651] transition hover:bg-white/60 hover:text-[#131b2e]"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <form wire:submit="createManualToken" class="space-y-4">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-[#131b2e]">Sumber Trigger</label>
                        <select
                            wire:model="newSourceTrigger"
                            class="w-full rounded-xl border border-[#c5c5d3] bg-white px-3 py-2 text-sm text-[#131b2e] focus:border-[#1e3a8a] focus:ring-1 focus:ring-[#1e3a8a] focus:outline-none"
                        >
                            @foreach (\App\Enums\SourceTrigger::cases() as $trigger)
                                <option value="{{ $trigger->value }}">{{ $trigger->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-[#131b2e]">Kuota Prompt</label>
                        <input
                            type="number"
                            min="1"
                            max="100"
                            wire:model="newMaxUses"
                            class="w-full rounded-xl border border-[#c5c5d3] bg-white px-3 py-2 text-sm text-[#131b2e] tabular-nums focus:border-[#1e3a8a] focus:ring-1 focus:ring-[#1e3a8a] focus:outline-none"
                        >
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-[#131b2e]">Masa Berlaku (Hari, Opsional)</label>
                        <input
                            type="number"
                            min="1"
                            max="365"
                            placeholder="Kosongkan jika tanpa batas waktu"
                            wire:model="newExpiresInDays"
                            class="w-full rounded-xl border border-[#c5c5d3] bg-white px-3 py-2 text-sm text-[#131b2e] tabular-nums focus:border-[#1e3a8a] focus:ring-1 focus:ring-[#1e3a8a] focus:outline-none"
                        >
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            wire:click="closeGenerateModal"
                            class="rounded-xl border border-[#c5c5d3] bg-white px-4 py-2 text-sm font-semibold text-[#131b2e] transition hover:bg-gray-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-[#850024] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#5c0016] active:scale-95"
                        >
                            Buat Token
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</x-filament-panels::page>
