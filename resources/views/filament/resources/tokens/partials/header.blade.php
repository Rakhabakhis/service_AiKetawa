<div class="flex flex-col gap-3 pt-1 pb-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-baseline gap-2">
        <h1 class="text-2xl font-extrabold tracking-tight text-[#0f172a]">Manajemen Token</h1>
        <span class="text-sm font-medium text-[#64748b]">/ Operations &amp; Token Ledger</span>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        {{-- Mode Switcher: Daftar Token <-> Matriks Rekap --}}
        <div class="inline-flex items-center rounded-xl border border-slate-200/80 bg-white/85 p-1 shadow-xs backdrop-blur-sm" role="group" aria-label="Mode tampilan Manajemen Token">
            <button
                type="button"
                wire:click="setViewMode('list')"
                @class([
                    'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all duration-150',
                    'bg-[#0f172a] text-white shadow-xs' => $this->viewMode === 'list',
                    'text-[#475569] hover:text-[#0f172a]' => $this->viewMode !== 'list',
                ])
            >
                <x-filament::icon icon="heroicon-o-table-cells" class="h-3.5 w-3.5" />
                <span>Daftar Token</span>
            </button>
            <button
                type="button"
                wire:click="setViewMode('matrix')"
                @class([
                    'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-all duration-150',
                    'bg-[#0f172a] text-white shadow-xs' => $this->viewMode === 'matrix',
                    'text-[#475569] hover:text-[#0f172a]' => $this->viewMode !== 'matrix',
                ])
            >
                <x-filament::icon icon="heroicon-o-chart-bar-square" class="h-3.5 w-3.5" />
                <span>Matriks Rekap</span>
            </button>
        </div>

        <button
            type="button"
            wire:click="mountAction('export_csv')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white/90 px-3 py-2 text-xs font-bold text-[#1e293b] shadow-xs transition hover:bg-white active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5 text-[#475569]" />
            <span>Export CSV</span>
        </button>

        <button
            type="button"
            wire:click="mountAction('generate_manual')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#850024] px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-[#5c0016] active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-plus" class="h-3.5 w-3.5" />
            <span>Generate Token Manual</span>
        </button>
    </div>
</div>
