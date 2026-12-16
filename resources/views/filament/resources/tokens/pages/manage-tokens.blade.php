@php
    use App\Enums\SourceTrigger;
    use App\Enums\TokenStatus;
@endphp

<x-filament-panels::page>
    <div class="space-y-4">
        @if ($viewMode === 'list')
            {{-- Inline Horizontal Filter Bar (Gaya Ledger Operasional) --}}
            <form
                wire:submit="applyListFilters"
                class="rounded-2xl border border-slate-200/90 bg-white px-4 py-3.5 shadow-sm"
            >
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-[135px] flex-1 sm:flex-none">
                        <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                            <x-filament::icon icon="heroicon-o-calendar" class="h-3.5 w-3.5" />
                            <span>Start Date</span>
                        </label>
                        <input
                            type="date"
                            wire:model="filterStartDate"
                            @disabled($allTime)
                            @class([
                                'w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] tabular-nums focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none',
                                'opacity-50 cursor-not-allowed bg-slate-50' => $allTime,
                            ])
                        >
                    </div>

                    <div class="min-w-[135px] flex-1 sm:flex-none">
                        <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                            <x-filament::icon icon="heroicon-o-calendar" class="h-3.5 w-3.5" />
                            <span>End Date</span>
                        </label>
                        <input
                            type="date"
                            wire:model="filterEndDate"
                            @disabled($allTime)
                            @class([
                                'w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] tabular-nums focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none',
                                'opacity-50 cursor-not-allowed bg-slate-50' => $allTime,
                            ])
                        >
                    </div>

                    <div class="min-w-[190px] flex-1">
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                                <x-filament::icon icon="heroicon-o-ticket" class="h-3.5 w-3.5" />
                                <span>Kode / Ref</span>
                            </label>
                            <label class="inline-flex cursor-pointer items-center gap-1 text-[11px] font-semibold text-[#0f172a]">
                                <input
                                    type="checkbox"
                                    wire:model.live="allTime"
                                    class="h-3.5 w-3.5 rounded border-slate-300 text-[#0f172a] focus:ring-[#0f172a]"
                                >
                                <span>Semua Waktu</span>
                            </label>
                        </div>
                        <input
                            type="text"
                            wire:model="filterSearch"
                            placeholder="KTW... / ref_... / SHDC-... / Trigger"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-mono text-[#0f172a] placeholder:text-slate-400 focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                        >
                    </div>

                    <div class="min-w-[140px] flex-1 sm:flex-none">
                        <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                            <x-filament::icon icon="heroicon-o-share" class="h-3.5 w-3.5" />
                            <span>Sumber</span>
                        </label>
                        <select
                            wire:model="filterSource"
                            class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                        >
                            <option value="">-- All --</option>
                            @foreach (SourceTrigger::cases() as $trigger)
                                <option value="{{ $trigger->value }}">{{ $trigger->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-[130px] flex-1 sm:flex-none">
                        <label class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-[#64748b]">
                            <x-filament::icon icon="heroicon-o-signal" class="h-3.5 w-3.5" />
                            <span>Status</span>
                        </label>
                        <select
                            wire:model="filterStatus"
                            class="w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] focus:border-[#035388] focus:ring-1 focus:ring-[#035388] focus:outline-none"
                        >
                            <option value="">-- All --</option>
                            @foreach (TokenStatus::cases() as $status)
                                <option value="{{ $status->value }}">{{ strtoupper($status->value) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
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

            {{-- Data Container Card (Info Bar + Kolom Sheet + Tabel Rapat Filament) --}}
            @php
                $rowCount = $this->getFilteredRowCount();
                $generatedAt = now('Asia/Jakarta')->format('d M Y, H:i:s');
            @endphp
            <div class="rounded-2xl border border-slate-200/90 bg-white shadow-sm">
                {{-- Top Meta Strip --}}
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-t-2xl border-b border-slate-100 px-4 py-2.5">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-bold text-[#035388] tabular-nums">
                            <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5" />
                            <span>{{ number_format($rowCount, 0, ',', '.') }} row(s) found</span>
                        </span>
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
                    <span class="whitespace-nowrap">kode_token &nbsp; source_trigger &nbsp; used_count &nbsp; max_uses &nbsp; remaining &nbsp; status &nbsp; reference_id &nbsp; subscriber_label &nbsp; vas_trigger_code &nbsp; expires_at &nbsp; last_used_at &nbsp; created_at &nbsp; aksi</span>
                </div>

                {{-- Filament Spreadsheet Table --}}
                <div class="aiketawa-sheet-table">
                    {{ $this->table }}
                </div>
            </div>
        @else
            {{-- Mode 2: Matriks Rekap Periodik (Gaya Gambar 1) --}}
            @php
                $matrix = $this->getMatrixReport();
                $columns = $matrix['columns'];
                $groups = $matrix['groups'];
            @endphp

            {{-- Toolbar Granularity & Rentang Tanggal --}}
            <form
                wire:submit="applyMatrixFilters"
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/90 bg-white px-4 py-3 shadow-sm"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50/80 p-1">
                        <button
                            type="button"
                            wire:click="setMatrixGranularity('hourly')"
                            @class([
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                'bg-[#0f172a] text-white shadow-xs' => $matrixGranularity === 'hourly',
                                'text-[#475569] hover:text-[#0f172a]' => $matrixGranularity !== 'hourly',
                            ])
                        >
                            <x-filament::icon icon="heroicon-o-clock" class="h-3.5 w-3.5" />
                            <span>Per Jam</span>
                            <span class="rounded px-1.5 py-0.5 text-[10px] {{ $matrixGranularity === 'hourly' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">24</span>
                        </button>

                        <button
                            type="button"
                            wire:click="setMatrixGranularity('daily')"
                            @class([
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                'bg-[#0f172a] text-white shadow-xs' => $matrixGranularity === 'daily',
                                'text-[#475569] hover:text-[#0f172a]' => $matrixGranularity !== 'daily',
                            ])
                        >
                            <x-filament::icon icon="heroicon-o-calendar-days" class="h-3.5 w-3.5" />
                            <span>Per Hari</span>
                            <span class="rounded px-1.5 py-0.5 text-[10px] {{ $matrixGranularity === 'daily' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">{{ count($columns) }}</span>
                        </button>

                        <button
                            type="button"
                            wire:click="setMatrixGranularity('monthly')"
                            @class([
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                'bg-[#0f172a] text-white shadow-xs' => $matrixGranularity === 'monthly',
                                'text-[#475569] hover:text-[#0f172a]' => $matrixGranularity !== 'monthly',
                            ])
                        >
                            <x-filament::icon icon="heroicon-o-calendar" class="h-3.5 w-3.5" />
                            <span>Per Bulan</span>
                            <span class="rounded px-1.5 py-0.5 text-[10px] {{ $matrixGranularity === 'monthly' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700' }}">12</span>
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <label class="font-bold text-[#64748b] uppercase">Dari:</label>
                        <input
                            type="date"
                            wire:model="matrixFromDate"
                            class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] tabular-nums focus:border-[#0284c7] focus:outline-none"
                        >
                        <label class="font-bold text-[#64748b] uppercase">Sampai:</label>
                        <input
                            type="date"
                            wire:model="matrixToDate"
                            class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-[#0f172a] tabular-nums focus:border-[#0284c7] focus:outline-none"
                        >
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#0284c7] px-3.5 py-1.5 text-xs font-bold text-white shadow-xs transition hover:bg-[#0369a1] active:scale-95"
                    >
                        <x-filament::icon icon="heroicon-o-funnel" class="h-3.5 w-3.5" />
                        <span>Filter</span>
                    </button>

                    <button
                        type="button"
                        wire:click="refreshMatrix"
                        title="Segarkan Data Matriks"
                        class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-slate-200 bg-white p-1.5 text-[#475569] transition hover:bg-slate-50 hover:text-[#0f172a]"
                    >
                        <x-filament::icon icon="heroicon-o-arrow-path" class="h-4 w-4" />
                    </button>

                    <span class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 tabular-nums">
                        <x-filament::icon icon="heroicon-o-check-circle" class="h-3.5 w-3.5 text-emerald-600" />
                        <span>Token Aktif ({{ number_format($matrix['activeCount'], 0, ',', '.') }})</span>
                    </span>
                </div>
            </form>

            {{-- Tabel Matriks Sheet --}}
            <div class="overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 px-4 py-2 text-[11px] text-[#64748b]">
                    <span>Generated on {{ $matrix['generatedAt'] }}</span>
                    <span>Token Terbit / Kuota Terbit / Kuota Terpakai / Redemption % = Terpakai ÷ Kuota</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/90 text-[#1e293b]">
                                <th
                                    rowspan="2"
                                    class="sticky left-0 z-20 min-w-[180px] border-r border-slate-200 bg-slate-50 px-4 py-2.5 text-left text-xs font-extrabold text-[#0f172a]"
                                >
                                    Metrik / Sumber
                                </th>
                                <th
                                    colspan="2"
                                    class="border-r border-slate-200 bg-emerald-50/90 px-3 py-1.5 text-center text-[11px] font-extrabold text-emerald-800"
                                >
                                    Bulan Ini ({{ $matrix['monthLabel'] }})
                                </th>
                                @foreach ($columns as $col)
                                    <th
                                        @class([
                                            'min-w-[68px] border-r border-slate-200/70 px-2.5 py-1.5 text-center text-[11px] font-extrabold tabular-nums',
                                            'bg-sky-50 text-[#035388]' => $col['highlight'],
                                            'text-[#1e293b]' => ! $col['highlight'],
                                        ])
                                    >
                                        {{ $col['top'] }}
                                    </th>
                                @endforeach
                            </tr>
                            <tr class="border-b border-slate-200 bg-slate-50/70 text-[10px] font-semibold text-[#64748b]">
                                <th class="min-w-[78px] border-r border-slate-200/70 bg-emerald-50/60 px-2.5 py-1 text-right text-emerald-800">
                                    Rata-rata
                                </th>
                                <th class="min-w-[82px] border-r border-slate-200 bg-emerald-50/60 px-2.5 py-1 text-right font-extrabold text-emerald-900">
                                    Total
                                </th>
                                @foreach ($columns as $col)
                                    <th
                                        @class([
                                            'border-r border-slate-200/70 px-2.5 py-1 text-center font-semibold',
                                            'bg-sky-50/70 text-[#035388]' => $col['highlight'],
                                            'text-[#64748b]' => ! $col['highlight'],
                                        ])
                                    >
                                        {{ $col['bottom'] }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70">
                            @foreach ($groups as $group)
                                <tr class="border-y border-amber-200/80 bg-amber-50/90">
                                    <td
                                        colspan="{{ count($columns) + 3 }}"
                                        class="sticky left-0 px-4 py-1.5 text-[11px] font-extrabold tracking-wide text-amber-900"
                                    >
                                        ● {{ $group['title'] }}
                                    </td>
                                </tr>
                                @foreach ($group['rows'] as $row)
                                    @php
                                        $textTone = match ($row['tone']) {
                                            'emerald' => 'text-emerald-700 font-semibold',
                                            'sky' => 'text-[#0284c7] font-semibold',
                                            'amber' => 'text-amber-700 font-semibold',
                                            'rose' => 'text-rose-600 font-semibold',
                                            default => 'text-[#0f172a] font-medium',
                                        };
                                    @endphp
                                    <tr class="transition-colors hover:bg-slate-50/80">
                                        <td class="sticky left-0 z-10 border-r border-slate-200 bg-white px-4 py-2 text-[11px] font-bold text-[#334155]">
                                            {{ $row['label'] }}
                                        </td>
                                        <td class="border-r border-slate-200/70 bg-emerald-50/35 px-2.5 py-2 text-right tabular-nums {{ $textTone }}">
                                            {{ $row['avg'] }}
                                        </td>
                                        <td class="border-r border-slate-200 bg-emerald-50/55 px-2.5 py-2 text-right font-extrabold tabular-nums {{ $textTone }}">
                                            {{ $row['total'] }}
                                        </td>
                                        @foreach ($columns as $col)
                                            <td
                                                @class([
                                                    'border-r border-slate-200/60 px-2.5 py-2 text-right tabular-nums',
                                                    'bg-sky-50/45' => $col['highlight'],
                                                    $textTone,
                                                ])
                                            >
                                                {{ $row['cells'][$col['key']] ?? '0' }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    @if ($viewMode !== 'list')
        <x-filament-actions::modals />
    @endif
</x-filament-panels::page>
