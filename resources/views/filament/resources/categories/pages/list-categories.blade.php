<x-filament-panels::page>
    <div class="space-y-4">
        {{-- Inline Filter Bar --}}
        <form
            wire:submit="applyListFilters"
            class="rounded-2xl border border-slate-200/90 bg-white px-4 py-3.5 shadow-sm"
        >
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-[220px] flex-1">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-3.5 w-3.5" />
                        <span>Nama / Slug Kategori</span>
                    </label>
                    <input
                        type="text"
                        wire:model="filterSearch"
                        placeholder="Receh / cinta / kantor..."
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-mono text-xs text-[#0f172a] placeholder:text-slate-400 focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                </div>

                <div class="min-w-[165px] flex-1 sm:flex-none">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-tag" class="h-3.5 w-3.5" />
                        <span>Kelengkapan Jokes</span>
                    </label>
                    <select
                        wire:model="filterJokeStatus"
                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                        <option value="">-- All --</option>
                        <option value="has_jokes">Sudah Ada Jokes</option>
                        <option value="empty">Belum Ada Jokes (0)</option>
                    </select>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        wire:click="resetListFilters"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-[#475569] transition hover:bg-slate-50 hover:text-[#0f172a]"
                    >
                        <x-filament::icon icon="heroicon-o-arrow-path" class="h-3.5 w-3.5" />
                        <span>reset</span>
                    </button>
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#0f172a] px-4 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#1e293b] active:scale-95"
                    >
                        <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-3.5 w-3.5" />
                        <span>submit</span>
                    </button>
                </div>
            </div>
        </form>

        {{-- Data Container Card (Info Bar + Formula Bar + Tabel Google Spreadsheet) --}}
        @php
            $summary = $this->getCategorySummary();
            $generatedAt = now('Asia/Jakarta')->format('d M Y, H:i:s');
        @endphp
        <div class="rounded-2xl border border-slate-200/90 bg-white shadow-sm">
            {{-- Top Meta Strip --}}
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-t-2xl border-b border-slate-100 px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-bold text-[#035388] tabular-nums">
                        <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5" />
                        <span>{{ number_format($summary['count'], 0, ',', '.') }} row(s) found</span>
                    </span>
                    <span class="inline-flex items-center rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1 text-[11px] font-bold text-emerald-800 tabular-nums">
                        Terisi {{ $summary['with_jokes'] }}/{{ $summary['count'] }}
                    </span>
                    <span class="inline-flex items-center rounded-lg border border-violet-200 bg-violet-50 px-2 py-1 text-[11px] font-bold text-[#6d28d9] tabular-nums">
                        Total {{ number_format($summary['total_jokes'], 0, ',', '.') }} jokes
                    </span>
                    <span class="text-xs font-medium text-[#64748b] tabular-nums">
                        • Generated {{ $generatedAt }} WIB
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        wire:click="toggleTableReordering"
                        title="Urutkan ulang data"
                        @class([
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition',
                            'border-sky-300 bg-sky-50 text-[#035388]' => $isTableReordering,
                            'border-slate-200 bg-slate-50 text-[#475569] hover:bg-slate-100 hover:text-[#0f172a]' => ! $isTableReordering,
                        ])
                    >
                        <x-filament::icon icon="{{ $isTableReordering ? 'heroicon-o-check' : 'heroicon-o-arrows-up-down' }}" class="h-3.5 w-3.5" />
                        <span>{{ $isTableReordering ? 'Selesai Urutkan' : 'Urutkan Data' }}</span>
                    </button>

                    <button
                        type="button"
                        wire:click="toggleFullWidthView"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-[#475569] transition hover:bg-slate-100 hover:text-[#0f172a]"
                    >
                        <x-filament::icon icon="heroicon-o-arrows-pointing-out" class="h-3.5 w-3.5" />
                        <span>{{ $fullWidthView ? 'Full-Width View Active' : 'Standard Width' }}</span>
                    </button>
                </div>
            </div>

            {{-- Schema Bar Ala Formula Bar Google Sheets --}}
            <div class="flex items-center gap-2 overflow-x-auto border-b border-amber-200/70 bg-amber-50/85 px-4 py-1 font-mono text-[10px] font-semibold text-amber-800">
                <span class="rounded border border-amber-300/80 bg-white/80 px-1.5 py-0.5 text-[9.5px] font-extrabold italic text-amber-900">fx</span>
                <span class="whitespace-nowrap">sort_order (drag &amp; drop) &nbsp; image_path &nbsp; name &nbsp; slug &nbsp; static_jokes_count &nbsp; updated_at &nbsp; aksi</span>
            </div>

            {{-- Filament Spreadsheet Table --}}
            <div class="aiketawa-sheet-table aiketawa-categories-sheet">
                {{ $this->table }}
            </div>
        </div>
    </div>
</x-filament-panels::page>
