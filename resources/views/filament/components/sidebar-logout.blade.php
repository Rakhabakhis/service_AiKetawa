<div class="fi-sidebar-custom-footer mx-3 mb-3.5 border-t border-white/15 pt-3">
    <div class="flex items-center gap-1.5">
        <form method="POST" action="{{ filament()->getLogoutUrl() }}" class="min-w-0 flex-1">
            @csrf
            <button
                type="submit"
                class="fi-sidebar-logout-btn flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-xs font-semibold text-blue-100 transition hover:bg-white/10 hover:text-white"
                title="Keluar Panel"
            >
                <span class="flex items-center gap-2">
                    <x-filament::icon icon="heroicon-o-arrow-right-on-rectangle" class="h-4 w-4 shrink-0 text-blue-200" />
                    <span class="fi-sidebar-logout-label truncate">Keluar Panel</span>
                </span>
                <x-filament::icon icon="heroicon-o-arrow-right" class="fi-sidebar-logout-arrow h-3.5 w-3.5 shrink-0 text-blue-300" />
            </button>
        </form>

        <a
            href="{{ filament()->getProfileUrl() }}"
            title="Profil & Pengaturan 2FA"
            aria-label="Profil & Pengaturan 2FA"
            class="fi-sidebar-profile-btn flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-blue-200 transition hover:bg-white/10 hover:text-white"
        >
            <x-filament::icon icon="heroicon-o-user-circle" class="h-4 w-4" />
        </a>
    </div>
</div>
