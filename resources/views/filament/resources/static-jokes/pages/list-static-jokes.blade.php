<x-filament-panels::page>
    <div class="space-y-4">
        {{-- Inline Filter Bar --}}
        <form
            wire:submit="applyListFilters"
            class="rounded-2xl border border-slate-200/90 bg-white px-4 py-3.5 shadow-sm"
        >
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-[210px] flex-1">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-3.5 w-3.5" />
                        <span>Konten / Slug</span>
                    </label>
                    <input
                        type="text"
                        wire:model="filterSearch"
                        placeholder="Cari isi joke atau slug..."
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 font-mono text-xs text-[#0f172a] placeholder:text-slate-400 focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                </div>

                <div class="min-w-[140px] flex-1 sm:flex-none">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-tag" class="h-3.5 w-3.5" />
                        <span>Kategori</span>
                    </label>
                    <select
                        wire:model="filterCategory"
                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                        <option value="">-- All --</option>
                        @foreach ($this->getCategoryOptions() as $categoryOption)
                            <option value="{{ $categoryOption->id }}">{{ $categoryOption->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[130px] flex-1 sm:flex-none">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-cpu-chip" class="h-3.5 w-3.5" />
                        <span>Sumber</span>
                    </label>
                    <select
                        wire:model="filterSource"
                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                        <option value="">-- All --</option>
                        <option value="manual">Manual</option>
                        <option value="ai_auto">AI Auto</option>
                    </select>
                </div>

                <div class="min-w-[130px] flex-1 sm:flex-none">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-lock-open" class="h-3.5 w-3.5" />
                        <span>Hak Akses</span>
                    </label>
                    <select
                        wire:model="filterAccess"
                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                        <option value="">-- All --</option>
                        <option value="public">Public (Gratis)</option>
                        <option value="exclusive">Exclusive (Token)</option>
                    </select>
                </div>

                <div class="min-w-[140px] flex-1 sm:flex-none">
                    <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                        <x-filament::icon icon="heroicon-o-eye" class="h-3.5 w-3.5" />
                        <span>Status Tayang</span>
                    </label>
                    <select
                        wire:model="filterPublishState"
                        class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                    >
                        <option value="">-- All --</option>
                        <option value="published">Tayang</option>
                        <option value="draft">Draft / Review</option>
                        <option value="scheduled">Terjadwal</option>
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

        {{-- Data Container Card --}}
        @php
            $summary = $this->getJokeSummary();
            $generatedAt = now('Asia/Jakarta')->format('d M Y, H:i:s');
            $publishModeText = $summary['publish_mode'] === 'draft_review' ? 'Draft Review' : 'Auto Publish';
            $featuredModeText = match ($summary['featured_mode']) {
                'first_category' => 'Featured: Pertama',
                'all_categories' => 'Featured: Semua',
                'none' => 'Featured: Manual',
                default => 'Featured: Rotasi 1',
            };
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
                        Tayang {{ number_format($summary['published'], 0, ',', '.') }}
                    </span>
                    @if ($summary['draft'] > 0)
                        <span class="inline-flex items-center rounded-lg border border-amber-200 bg-amber-50 px-2 py-1 text-[11px] font-bold text-amber-800 tabular-nums">
                            Draft {{ number_format($summary['draft'], 0, ',', '.') }}
                        </span>
                    @endif
                    <span class="inline-flex items-center rounded-lg border border-violet-200 bg-violet-50 px-2 py-1 text-[11px] font-bold text-[#6d28d9] tabular-nums">
                        AI Auto {{ number_format($summary['ai_auto'], 0, ',', '.') }}
                    </span>
                    <a
                        href="{{ \App\Filament\Pages\SiteAndAiSettingsPage::getUrl() }}"
                        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] font-semibold text-[#475569] transition hover:border-sky-300 hover:text-[#035388]"
                        title="Ubah mode auto-generate harian di Pengaturan Sistem & AI"
                    >
                        <x-filament::icon icon="heroicon-o-cog-6-tooth" class="h-3 w-3" />
                        <span>{{ $summary['auto_enabled'] ? "{$publishModeText} • {$featuredModeText}" : 'Auto Scheduler: Nonaktif' }}</span>
                    </a>
                    <span class="text-xs font-medium text-[#64748b] tabular-nums">
                        • Generated {{ $generatedAt }} WIB
                    </span>
                </div>

                <button
                    type="button"
                    wire:click="toggleFullWidthView"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-[#475569] transition hover:bg-slate-100 hover:text-[#0f172a]"
                >
                    <x-filament::icon icon="heroicon-o-arrows-pointing-out" class="h-3.5 w-3.5" />
                    <span>{{ $fullWidthView ? 'Full-Width View Active' : 'Standard Width' }}</span>
                </button>
            </div>

            {{-- Schema Bar Ala Formula Bar Google Sheets --}}
            <div class="flex items-center gap-2 overflow-x-auto border-b border-amber-200/70 bg-amber-50/85 px-4 py-1 font-mono text-[10px] font-semibold text-amber-800">
                <span class="rounded border border-amber-300/80 bg-white/80 px-1.5 py-0.5 text-[9.5px] font-extrabold italic text-amber-900">fx</span>
                <span class="whitespace-nowrap">category_id &nbsp; content &nbsp; source_type &nbsp; access_level &nbsp; status &nbsp; is_daily_featured &nbsp; likes_count &nbsp; published_at &nbsp; aksi</span>
            </div>

            {{-- Filament Spreadsheet Table --}}
            <div class="aiketawa-sheet-table">
                {{ $this->table }}
            </div>
        </div>
    </div>
</x-filament-panels::page>
