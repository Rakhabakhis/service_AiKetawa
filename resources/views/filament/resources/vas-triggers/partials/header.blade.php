<div class="flex flex-col gap-3 pt-1 pb-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-baseline gap-2">
        <h1 class="text-2xl font-extrabold tracking-tight text-[#0f172a]">Mapping Trigger VAS</h1>
        <span class="text-sm font-medium text-[#64748b]">/ Telco Billing, 2-Day Renewal &amp; Content API Rules</span>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <button
            type="button"
            wire:click="mountAction('test_outbound_callback')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-[#035388] shadow-xs transition hover:bg-sky-100 active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-bolt" class="h-3.5 w-3.5 text-[#035388]" />
            <span>Tes Koneksi VAS</span>
        </button>

        <button
            type="button"
            wire:click="mountAction('api_guide')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white/90 px-3 py-2 text-xs font-bold text-[#1e293b] shadow-xs transition hover:bg-white active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-code-bracket" class="h-3.5 w-3.5 text-[#475569]" />
            <span>Panduan Endpoint &amp; HMAC</span>
        </button>

        <button
            type="button"
            wire:click="mountAction('create')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#850024] px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-[#5c0016] active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-plus" class="h-3.5 w-3.5" />
            <span>Tambah Mapping Trigger</span>
        </button>
    </div>
</div>
