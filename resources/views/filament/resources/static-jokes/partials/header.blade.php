<div class="flex flex-col gap-3 pt-1 pb-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-baseline gap-2">
        <h1 class="text-2xl font-extrabold tracking-tight text-[#0f172a]">Jokes Statis</h1>
        <span class="text-sm font-medium text-[#64748b]">/ Daily Humor Bank &amp; Moderation</span>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <button
            type="button"
            wire:click="mountAction('generate_daily_now')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-[#035388] shadow-xs transition hover:bg-sky-100 active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-sparkles" class="h-3.5 w-3.5 text-[#035388]" />
            <span>Generate AI Hari Ini</span>
        </button>

        <button
            type="button"
            wire:click="mountAction('export_csv')"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200/90 bg-white/90 px-3 py-2 text-xs font-bold text-[#1e293b] shadow-xs transition hover:bg-white active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5 text-[#475569]" />
            <span>Export CSV</span>
        </button>

        <a
            href="{{ \App\Filament\Resources\StaticJokes\StaticJokeResource::getUrl('create') }}"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#850024] px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-[#5c0016] active:scale-95"
        >
            <x-filament::icon icon="heroicon-o-plus" class="h-3.5 w-3.5" />
            <span>Tambah Joke</span>
        </a>
    </div>
</div>
