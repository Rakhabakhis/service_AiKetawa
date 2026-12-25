@php
    $tokenPayload = $activeToken ? [
        'code' => $activeToken->code,
        'status' => $activeToken->status->value,
        'status_label' => $activeToken->status->label(),
        'max_uses' => $activeToken->max_uses,
        'used_count' => $activeToken->used_count,
        'remaining_uses' => $activeToken->remainingUses(),
        'subscriber_label' => $activeToken->subscriber_label,
        'expires_at' => $activeToken->expires_at?->toIso8601String(),
    ] : null;

    $initialAiHistory = $activeToken
        ? app(\App\Services\Ai\AiGenerationHistoryService::class)->list($activeToken)
        : [];

    $initialLeaderboardSummary = ($activeToken && filled($activeToken->subscriber_hash))
        ? app(\App\Services\Leaderboard\LeaderboardService::class)->getSubscriberSummary($activeToken->subscriber_hash)
        : null;

    $settingSvc = app(\App\Services\Content\SiteSettingService::class);
    $entryPopupConfig = $settingSvc->getEntryPopupConfig();
    $premiumConfig = $settingSvc->getPremiumPopupConfig();
    $publicQuotaData = ($publicJokeQuota ?? null)
        ?? ($activeToken ? null : app(\App\Services\Content\PublicJokeQuotaService::class)->status(request()));
    $publicCatQuotaData = ($publicCategoryQuota ?? null)
        ?? ($activeToken ? null : app(\App\Services\Content\PublicJokeQuotaService::class)->categoryStatus(request()));
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'AI Ketawa × Telkomsel — Hiburan & Jokes AI Harian')</title>
    <meta name="description" content="@yield('description', 'Bikin jokes receh, satir kantoran, hingga tebak-tebakan lucu dalam hitungan detik bersama AI Ketawa.')">

    {{-- Open Graph Meta Tags --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="AI Ketawa">
    <meta property="og:title" content="@yield('og_title', 'AI Ketawa × Telkomsel — Hiburan & Jokes AI Harian')">
    <meta property="og:description" content="@yield('og_description', 'Platform hiburan jokes AI berbahasa Indonesia, jokes harian, dan tantangan lucu.')">
    <meta property="og:url" content="@yield('og_url', url()->current())">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="min-h-dvh flex flex-col bg-background text-on-background font-sans antialiased selection:bg-secondary-container selection:text-on-secondary-fixed"
    x-data="aiKetawaApp({
        token: @js($tokenPayload),
        aiHistory: @js($initialAiHistory),
        leaderboardSummary: @js($initialLeaderboardSummary),
        entryPopup: @js($entryPopupConfig),
        publicJokeQuota: @js($publicQuotaData),
        publicCategoryQuota: @js($publicCatQuotaData),
        promptMaxLength: {{ (int) config('aiketawa.ai.prompt_max_length', 300) }},
        packageActivationUrl: @js($packageInfo['activation_url'] ?? route('faq'))
    })"
>
    {{-- Top Navigation Bar (Mobile Compact & Desktop Inline) --}}
    <header class="sticky top-0 z-50 w-full bg-surface-container-lowest/95 backdrop-blur-sm border-b border-outline-variant/30 shadow-xs">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 active:scale-95 transition-transform duration-150 shrink-0">
                <div class="flex h-8 w-8 items-center justify-center rounded-full bg-secondary-container shadow-xs">
                    <svg class="h-5 w-5 text-on-secondary-fixed" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-3.5 7c.83 0 1.5.67 1.5 1.5S9.33 12 8.5 12 7 11.33 7 10.5 7.67 9 8.5 9zm7 0c.83 0 1.5.67 1.5 1.5S16.33 12 15.5 12 14 11.33 14 10.5 14.67 9 15.5 9zm-3.5 8.5c-2.67 0-4.92-1.67-5.74-4h11.48c-.82 2.33-3.07 4-5.74 4z"/>
                    </svg>
                </div>
                <span class="font-display text-lg font-extrabold tracking-tight text-primary">AI Ketawa</span>
            </a>

            {{-- Desktop Navigation Links --}}
            <nav aria-label="Navigasi utama" class="hidden md:flex items-center gap-1.5">
                <a
                    href="{{ route('home') }}"
                    @if (request()->routeIs('home')) aria-current="page" @endif
                    @class([
                        'inline-flex min-h-10 items-center rounded-full px-3.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        'bg-primary-fixed text-primary font-bold shadow-2xs ring-1 ring-primary/15' => request()->routeIs('home'),
                        'text-on-surface-variant font-semibold hover:bg-surface-container-low hover:text-primary' => ! request()->routeIs('home'),
                    ])
                >
                    Beranda
                </a>
                <a
                    href="{{ route('jokes.index') }}"
                    @if (request()->routeIs('jokes.*')) aria-current="page" @endif
                    @class([
                        'inline-flex min-h-10 items-center rounded-full px-3.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        'bg-primary-fixed text-primary font-bold shadow-2xs ring-1 ring-primary/15' => request()->routeIs('jokes.*'),
                        'text-on-surface-variant font-semibold hover:bg-surface-container-low hover:text-primary' => ! request()->routeIs('jokes.*'),
                    ])
                >
                    Jokes
                </a>
                <a
                    href="{{ route('quizzes.index') }}"
                    @if (request()->routeIs('quizzes.*')) aria-current="page" @endif
                    @class([
                        'inline-flex min-h-10 items-center rounded-full px-3.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        'bg-primary-fixed text-primary font-bold shadow-2xs ring-1 ring-primary/15' => request()->routeIs('quizzes.*'),
                        'text-on-surface-variant font-semibold hover:bg-surface-container-low hover:text-primary' => ! request()->routeIs('quizzes.*'),
                    ])
                >
                    Kuis
                </a>
                <a
                    href="{{ route('faq') }}"
                    @if (request()->routeIs('faq')) aria-current="page" @endif
                    @class([
                        'inline-flex min-h-10 items-center rounded-full px-3.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                        'bg-primary-fixed text-primary font-bold shadow-2xs ring-1 ring-primary/15' => request()->routeIs('faq'),
                        'text-on-surface-variant font-semibold hover:bg-surface-container-low hover:text-primary' => ! request()->routeIs('faq'),
                    ])
                >
                    FAQ &amp; Paket
                </a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                <div class="inline-flex items-center gap-1.5 rounded-full bg-tertiary-fixed px-2.5 py-1">
                    <span class="h-2 w-2 rounded-full bg-tertiary-container"></span>
                    <span class="text-[11px] font-bold text-on-tertiary-fixed-variant">Telkomsel</span>
                </div>

                <template x-if="token">
                    <button
                        type="button"
                        @click="openStatusModal()"
                        class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-full bg-primary px-3 py-1.5 text-xs font-bold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95"
                    >
                        <span>Cek Status</span>
                        <span class="rounded-full bg-secondary-container px-1.5 py-0.5 text-[10px] font-extrabold text-on-secondary-fixed tabular-nums" x-text="`${token.remaining_uses}/${token.max_uses}`"></span>
                    </button>
                </template>

                <template x-if="!token">
                    <button
                        type="button"
                        @click="openTokenModal()"
                        class="inline-flex min-h-9 cursor-pointer items-center rounded-full bg-primary px-3.5 py-1.5 text-xs font-bold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95"
                    >
                        Cek Status
                    </button>
                </template>
            </div>
        </div>
    </header>

    <main class="flex-1">
        @if (request()->query('token_link_error') === '1' && ! request()->routeIs('token.gate'))
            <div class="mx-auto max-w-6xl px-4 pt-4 sm:px-6">
                <div class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 shadow-xs sm:text-sm">
                    Link akses token tidak valid, kuota sudah habis, atau sudah kedaluwarsa. Klik <strong>Cek Status</strong> untuk memasukkan kode token baru.
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- Footer --}}
    <footer class="mt-8 bg-surface-container-low border-t border-outline-variant/30 pb-24 md:pb-8">
        <div class="mx-auto max-w-6xl px-4 py-7 sm:px-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-2">
                        <div class="flex items-center gap-2">
                            <div class="flex h-7 w-7 items-center justify-center rounded-full bg-secondary-container">
                                <svg class="h-4 w-4 text-on-secondary-fixed" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-3.5 7c.83 0 1.5.67 1.5 1.5S9.33 12 8.5 12 7 11.33 7 10.5 7.67 9 8.5 9zm7 0c.83 0 1.5.67 1.5 1.5S16.33 12 15.5 12 14 11.33 14 10.5 14.67 9 15.5 9zm-3.5 8.5c-2.67 0-4.92-1.67-5.74-4h11.48c-.82 2.33-3.07 4-5.74 4z"/>
                                </svg>
                            </div>
                            <span class="font-display text-base font-extrabold text-primary">AI Ketawa</span>
                        </div>
                        <div class="inline-flex items-center gap-1 rounded-full bg-tertiary-fixed px-2.5 py-0.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-tertiary-container"></span>
                            <span class="text-[11px] font-bold text-on-tertiary-fixed-variant">Telkomsel</span>
                        </div>
                    </div>
                    <p class="text-xs text-on-surface-variant">Ketawa hari ini, lebih baik esok.</p>
                </div>

                <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-on-surface-variant">
                    <a href="{{ route('home') }}" class="hover:text-primary transition-colors">Beranda</a>
                    <a href="{{ route('faq') }}" class="hover:text-primary transition-colors">FAQ &amp; Aktivasi Paket</a>
                    <span class="text-outline">&copy; {{ date('Y') }} AI Ketawa. Powered by Telkomsel.</span>
                </div>
            </div>
        </div>
    </footer>

    {{-- Mobile Floating Bottom Navigation Bar (< md only) --}}
    <nav
        aria-label="Navigasi bawah"
        class="md:hidden fixed bottom-3 left-3 right-3 mx-auto max-w-md z-40 rounded-3xl bg-surface-container-low/95 backdrop-blur-md shadow-lg border border-outline-variant/45 px-1.5 pt-1.5 pb-[max(0.375rem,env(safe-area-inset-bottom,0px))] grid grid-cols-5 items-center gap-1"
    >
        <a
            href="{{ route('home') }}"
            @if (request()->routeIs('home')) aria-current="page" @endif
            @class([
                'relative flex min-h-12 w-full flex-col items-center justify-center gap-0.5 rounded-2xl px-1 py-1 text-[10px] sm:text-[11px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                'bg-surface-container-lowest text-primary font-bold shadow-xs ring-1 ring-primary/15' => request()->routeIs('home'),
                'text-on-surface-variant font-semibold hover:bg-white/60 hover:text-primary' => ! request()->routeIs('home'),
            ])
        >
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ request()->routeIs('home') ? '2.3' : '1.9' }}" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z"/>
            </svg>
            <span class="truncate">Beranda</span>
            @if (request()->routeIs('home'))
                <span aria-hidden="true" class="h-0.5 w-4 rounded-full bg-primary"></span>
            @endif
        </a>

        <a
            href="{{ route('jokes.index') }}"
            @if (request()->routeIs('jokes.*')) aria-current="page" @endif
            @class([
                'relative flex min-h-12 w-full flex-col items-center justify-center gap-0.5 rounded-2xl px-1 py-1 text-[10px] sm:text-[11px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                'bg-surface-container-lowest text-primary font-bold shadow-xs ring-1 ring-primary/15' => request()->routeIs('jokes.*'),
                'text-on-surface-variant font-semibold hover:bg-white/60 hover:text-primary' => ! request()->routeIs('jokes.*'),
            ])
        >
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ request()->routeIs('jokes.*') ? '2.3' : '1.9' }}" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/>
                <path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/>
                <circle cx="9" cy="10" r="1" fill="currentColor"/>
                <circle cx="15" cy="10" r="1" fill="currentColor"/>
            </svg>
            <span class="truncate">Jokes</span>
            @if (request()->routeIs('jokes.*'))
                <span aria-hidden="true" class="h-0.5 w-4 rounded-full bg-primary"></span>
            @endif
        </a>

        <a
            href="{{ route('home') }}#tanya-ai-hero"
            @click="if (document.getElementById('ai-prompt-input')) { setTimeout(() => document.getElementById('ai-prompt-input').focus(), 200); }"
            class="relative z-10 flex min-h-12 w-full flex-col items-center justify-center gap-0.5 rounded-2xl bg-primary px-1 py-1.5 -mt-4 text-on-primary font-bold shadow-md ring-4 ring-surface-container-low transition hover:bg-primary-container active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary-container"
        >
            <svg class="h-5 w-5 shrink-0 text-secondary-container" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2l2.1 5.9L20 10l-5.9 2.1L12 18l-2.1-5.9L4 10l5.9-2.1L12 2zm7 12 1 2.8L23 18l-3 1.2L19 22l-1-2.8L15 18l3-1.2L19 14z"/>
            </svg>
            <span class="whitespace-nowrap text-[10px] leading-none sm:text-[11px]">Tanya AI</span>
        </a>

        <a
            href="{{ route('quizzes.index') }}"
            @if (request()->routeIs('quizzes.*')) aria-current="page" @endif
            @class([
                'relative flex min-h-12 w-full flex-col items-center justify-center gap-0.5 rounded-2xl px-1 py-1 text-[10px] sm:text-[11px] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                'bg-surface-container-lowest text-primary font-bold shadow-xs ring-1 ring-primary/15' => request()->routeIs('quizzes.*'),
                'text-on-surface-variant font-semibold hover:bg-white/60 hover:text-primary' => ! request()->routeIs('quizzes.*'),
            ])
        >
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ request()->routeIs('quizzes.*') ? '2.3' : '1.9' }}" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3m.08 4h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/>
            </svg>
            <span class="truncate">Kuis</span>
            @if (request()->routeIs('quizzes.*'))
                <span aria-hidden="true" class="h-0.5 w-4 rounded-full bg-primary"></span>
            @endif
        </a>

        <button
            type="button"
            @click="token ? openStatusModal() : openTokenModal()"
            class="relative flex min-h-12 w-full cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl px-1 py-1 text-[10px] sm:text-[11px] font-semibold text-on-surface-variant hover:bg-white/60 hover:text-primary transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
        >
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4m5.618-4.016A11.955 11.955 0 0 1 12 2.944a11.955 11.955 0 0 1-8.618 3.04A12.02 12.02 0 0 0 3 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016Z"/>
            </svg>
            <span class="truncate">Status</span>
        </button>
    </nav>

    {{-- Modal Input Kode Token --}}
    <dialog
        x-ref="tokenDialog"
        :closedby="(entryPopup?.strict && !token) ? 'none' : 'any'"
        @cancel.prevent="if (!(entryPopup?.strict && !token)) { closeTokenModal(); }"
        aria-labelledby="token-modal-title"
        class="m-auto w-[min(92vw,28rem)] rounded-2xl border border-outline-variant/60 bg-surface-container-lowest p-6 text-on-surface shadow-xl backdrop:bg-[#0B2161]/70 backdrop:backdrop-blur-xs"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 id="token-modal-title" class="text-xl font-extrabold text-primary">Masukkan Kode Token</h2>
                <p class="mt-1 text-sm text-on-surface-variant">Gunakan 1 kode token aktif untuk generate jokes AI &amp; akses konten eksklusif.</p>
            </div>
            <button
                type="button"
                x-show="!(entryPopup?.strict && !token)"
                @click="closeTokenModal()"
                aria-label="Tutup dialog"
                class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-outline-variant/60 bg-surface-container-low font-bold text-on-surface hover:bg-surface-container"
            >
                &times;
            </button>
        </div>

        <form @submit.prevent="submitToken()" class="mt-5 space-y-4">
            <div>
                <label for="modal-token-code" class="block text-sm font-bold text-on-surface">Kode Token</label>
                <input
                    id="modal-token-code"
                    name="token_code"
                    type="text"
                    x-model="tokenInput"
                    required
                    autofocus
                    autocorrect="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    enterkeyhint="done"
                    placeholder="Contoh: KTW8M2P9XQ"
                    class="mt-1.5 min-h-12 w-full rounded-xl border border-outline-variant bg-surface-container-low px-4 font-mono text-base font-bold uppercase tracking-wider text-on-surface placeholder:font-sans placeholder:text-sm placeholder:font-normal placeholder:normal-case placeholder:tracking-normal placeholder:text-outline focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none"
                >
            </div>

            <div role="status" aria-live="polite">
                <p x-show="tokenError" x-text="tokenError" class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700"></p>
            </div>

            <div class="flex flex-col gap-2.5 sm:flex-row">
                <button
                    type="submit"
                    :disabled="verifying"
                    class="inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center rounded-xl bg-primary px-4 text-sm font-extrabold text-on-primary transition hover:bg-primary-container disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-show="!verifying">Aktifkan Token</span>
                    <span x-show="verifying">Memeriksa...</span>
                </button>

                <a
                    :href="packageActivationUrl"
                    @click="window.trackAiKetawaEvent('package_cta_clicked')"
                    class="inline-flex min-h-12 items-center justify-center rounded-xl border border-outline-variant bg-white px-4 text-sm font-bold text-primary transition hover:bg-surface-container-low"
                >
                    Aktivasi Paket
                </a>
            </div>
        </form>

        <div class="mt-4 border-t border-outline-variant/30 pt-3 text-center">
            <button
                type="button"
                @click="closeTokenModal(); openPremiumModal();"
                class="cursor-pointer text-xs font-bold text-primary hover:underline"
            >
                Belum punya token? Lihat Fitur Premium &amp; Paket →
            </button>
        </div>
    </dialog>

    {{-- Modal Popup Fitur Premium (Sesuai Desain Royal Navy + White Pricing Card) --}}
    <dialog
        x-ref="premiumDialog"
        :closedby="(entryPopup?.strict && !token) ? 'none' : 'any'"
        @cancel.prevent="if (!(entryPopup?.strict && !token)) { closePremiumModal(); }"
        aria-labelledby="premium-modal-title"
        class="m-auto w-[min(94vw,25rem)] overflow-hidden rounded-3xl border border-white/15 bg-[#0B2161] p-5 text-white shadow-2xl backdrop:bg-[#0B2161]/75 backdrop:backdrop-blur-xs"
    >
        <div class="relative">
            <button
                type="button"
                x-show="!(entryPopup?.strict && !token)"
                @click="closePremiumModal()"
                aria-label="Tutup penawaran premium"
                class="absolute -top-1 -right-1 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white/15 text-base font-bold text-white transition hover:bg-white/25"
            >
                &times;
            </button>

            <div class="flex items-center gap-2 pr-8">
                <span class="text-xl" aria-hidden="true">👑</span>
                <h2 id="premium-modal-title" class="font-display text-2xl font-extrabold tracking-tight text-[#FED01B]">
                    {{ $premiumConfig['title'] }}
                </h2>
            </div>

            <p class="mt-1.5 text-sm leading-snug text-blue-100">
                {{ $premiumConfig['subtitle'] }}
            </p>

            {{-- Konteks Pemicu (Batas Klik Publik / Kategori / Kuis Terkunci) --}}
            <template x-if="premiumReason === 'joke_limit'">
                <div class="mt-3 rounded-xl border border-[#FED01B]/50 bg-[#FED01B]/15 px-3 py-2 text-xs font-semibold text-[#FFE083]">
                    Kuota baca gratis publik sudah habis. Aktifkan paket atau masukkan token untuk baca semua jokes sepuasnya!
                </div>
            </template>
            <template x-if="premiumReason === 'category_limit'">
                <div class="mt-3 rounded-xl border border-[#FED01B]/50 bg-[#FED01B]/15 px-3 py-2 text-xs font-semibold text-[#FFE083]">
                    Batas kategori gratis publik sudah tercapai. Aktifkan paket atau masukkan token untuk membuka semua kategori jokes!
                </div>
            </template>
            <template x-if="premiumReason === 'quiz_locked'">
                <div class="mt-3 rounded-xl border border-[#FED01B]/50 bg-[#FED01B]/15 px-3 py-2 text-xs font-semibold text-[#FFE083]">
                    Kuis interaktif &amp; poin Leaderboard khusus untuk pemilik paket / token aktif!
                </div>
            </template>

            {{-- Daftar Benefit --}}
            <ul class="mt-4 space-y-2.5 text-xs font-medium text-white sm:text-sm">
                @foreach ($premiumConfig['benefits'] as $benefit)
                    <li class="flex items-center gap-2.5">
                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#FED01B] text-[#0B2161]">
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                            </svg>
                        </span>
                        <span>{{ $benefit }}</span>
                    </li>
                @endforeach
            </ul>

            {{-- Speech Bubble Kuning + Maskot Lokal --}}
            <div class="mt-4 flex items-center justify-between gap-2">
                <div class="-rotate-2 rounded-2xl bg-[#FED01B] px-3.5 py-2 text-center text-xs font-extrabold leading-tight text-[#131b2e] shadow-md">
                    {{ $premiumConfig['badge_text'] }}
                </div>
                <img
                    src="{{ $premiumConfig['mascot_url'] }}"
                    alt="Maskot AI Ketawa"
                    class="h-24 w-24 shrink-0 rounded-2xl object-contain mix-blend-lighten select-none"
                    loading="lazy"
                >
            </div>

            {{-- Kartu Harga Putih --}}
            <div class="mt-2 rounded-2xl bg-white p-4 text-center text-[#131b2e] shadow-lg">
                <p class="text-xs font-semibold text-[#444651]">Paket Berlangganan</p>
                <div class="mt-1 flex items-baseline justify-center gap-1">
                    <span class="font-display text-3xl font-extrabold tracking-tight text-[#131b2e]">{{ $premiumConfig['price'] }}</span>
                    <span class="text-xs font-semibold text-[#444651]">{{ $premiumConfig['period'] }}</span>
                </div>
                <p class="mt-1 text-[11px] text-[#757682]">{{ $premiumConfig['billing_note'] }}</p>

                <a
                    :href="packageActivationUrl"
                    @click="window.trackAiKetawaEvent('premium_popup_activate_clicked')"
                    class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-full bg-[#E1062C] px-5 font-display text-sm font-extrabold text-white shadow-md transition hover:bg-[#b80523] active:scale-95"
                >
                    {{ $premiumConfig['cta_label'] }}
                </a>

                <a
                    href="{{ route('faq') }}"
                    class="mt-2.5 inline-block text-xs font-semibold text-[#444651] hover:text-[#0B2161] hover:underline"
                >
                    {{ $premiumConfig['terms_label'] }}
                </a>
            </div>

            <button
                type="button"
                @click="closePremiumModal(); openTokenModal();"
                class="mt-3 w-full cursor-pointer text-center text-xs font-bold text-[#FED01B] hover:underline"
            >
                Sudah punya kode token? Masukkan di sini →
            </button>
        </div>
    </dialog>

    {{-- Modal Cek Status Token --}}
    <dialog
        x-ref="statusDialog"
        closedby="any"
        aria-labelledby="status-modal-title"
        class="m-auto w-[min(92vw,28rem)] rounded-2xl border border-outline-variant/60 bg-surface-container-lowest p-6 text-on-surface shadow-xl"
    >
        <div class="flex items-start justify-between gap-4">
            <h2 id="status-modal-title" class="text-xl font-extrabold text-primary">Status Token Aktif</h2>
            <button
                type="button"
                @click="closeStatusModal()"
                aria-label="Tutup dialog"
                class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-outline-variant/60 bg-surface-container-low font-bold text-on-surface hover:bg-surface-container"
            >
                &times;
            </button>
        </div>

        <template x-if="token">
            <div class="mt-4 space-y-4">
                <div class="rounded-xl border border-outline-variant/50 bg-surface-container-low p-4">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Kode Token</span>
                        <span class="rounded-full bg-secondary-fixed px-2.5 py-0.5 text-xs font-bold text-on-secondary-fixed" x-text="token.status_label"></span>
                    </div>
                    <p class="mt-1 font-mono text-xl font-extrabold tracking-wider text-primary" x-text="token.code"></p>

                    <div class="mt-4 grid grid-cols-2 gap-3 border-t border-outline-variant/40 pt-3 text-sm">
                        <div>
                            <span class="block text-xs text-on-surface-variant">Sisa Kuota AI</span>
                            <span class="font-extrabold text-on-surface tabular-nums" x-text="`${token.remaining_uses} / ${token.max_uses}`"></span>
                        </div>
                        <div>
                            <span class="block text-xs text-on-surface-variant">Masa Berlaku</span>
                            <span class="font-semibold text-on-surface text-xs sm:text-sm" x-text="formatExpiry(token.expires_at)"></span>
                        </div>
                    </div>

                    <template x-if="token.subscriber_label">
                        <div class="mt-3 flex items-center justify-between border-t border-outline-variant/30 pt-2.5 text-xs">
                            <span class="text-on-surface-variant">Nickname Leaderboard</span>
                            <span class="font-bold text-primary" x-text="leaderboardSummary?.display_name ?? 'Aktif'"></span>
                        </div>
                    </template>
                </div>

                {{-- Ringkasan Leaderboard & Editor Nickname --}}
                <template x-if="leaderboardSummary">
                    <div class="space-y-2.5 rounded-xl border border-secondary-container/70 bg-secondary-fixed/40 p-3.5 text-xs">
                        <div class="flex items-center justify-between">
                            <div>
                                <span class="block font-bold text-on-secondary-fixed" x-text="leaderboardSummary.display_name"></span>
                                <span class="text-on-surface-variant" x-text="`${leaderboardSummary.ai_prompts_count} AI • ${leaderboardSummary.quizzes_completed_count} Kuis`"></span>
                            </div>
                            <div class="text-right tabular-nums">
                                <span class="block text-base font-extrabold text-primary" x-text="`#${leaderboardSummary.rank}`"></span>
                                <span class="font-bold text-on-secondary-fixed" x-text="`${leaderboardSummary.total_points} poin`"></span>
                            </div>
                        </div>

                        <form @submit.prevent="saveNickname()" class="flex items-center gap-2 border-t border-secondary-container/40 pt-2.5">
                            <input
                                type="text"
                                x-model="nicknameInput"
                                maxlength="20"
                                placeholder="Ubah nickname (3–20 huruf)"
                                class="min-h-8 flex-1 rounded-lg border border-outline-variant/70 bg-white px-2.5 text-xs text-on-surface placeholder:text-outline focus:border-primary focus:outline-none"
                            >
                            <button
                                type="submit"
                                :disabled="savingNickname"
                                class="inline-flex min-h-8 cursor-pointer items-center rounded-lg bg-primary px-3 text-[11px] font-bold text-white hover:bg-primary-container disabled:opacity-60"
                            >
                                <span x-show="!savingNickname">Simpan</span>
                                <span x-show="savingNickname">...</span>
                            </button>
                        </form>
                        <p x-show="nicknameMessage" x-text="nicknameMessage" class="text-[11px] font-semibold" :class="nicknameError ? 'text-rose-700' : 'text-green-800'"></p>
                    </div>
                </template>

                {{-- Riwayat Jokes AI dari Redis (Lintas Token per Subscriber) --}}
                <template x-if="aiHistory.length > 0">
                    <div class="rounded-xl border border-outline-variant/50 bg-surface-container-low/60 p-3">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-bold text-on-surface">Riwayat Jokes AI (<span x-text="aiHistory.length"></span>)</span>
                            <span class="text-[11px] text-on-surface-variant">Tersimpan otomatis</span>
                        </div>
                        <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                            <template x-for="item in aiHistory" :key="item.id">
                                <div class="rounded-lg border border-outline-variant/40 bg-white p-2.5 text-xs">
                                    <div class="mb-1 flex items-center justify-between gap-2">
                                        <span class="truncate font-bold text-primary" x-text="item.prompt"></span>
                                        <span class="shrink-0 rounded bg-surface-container px-1.5 py-0.5 text-[10px] font-semibold text-on-surface-variant" x-text="item.category || 'Umum'"></span>
                                    </div>
                                    <p class="line-clamp-2 text-on-surface-variant leading-relaxed" x-text="item.joke"></p>
                                    <div class="mt-2 flex items-center justify-end gap-2">
                                        <a
                                            :href="whatsappShareUrl(item.joke)"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="font-bold text-primary hover:underline"
                                        >
                                            Bagikan WA
                                        </a>
                                        <button
                                            type="button"
                                            @click="openHistoryItem(item)"
                                            class="cursor-pointer rounded-md bg-primary-fixed px-2 py-0.5 font-bold text-primary hover:brightness-95"
                                        >
                                            Buka
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="flex flex-col gap-2.5 sm:flex-row">
                    <button
                        type="button"
                        @click="closeStatusModal(); openTokenModal();"
                        class="inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center rounded-xl bg-secondary-container px-4 text-sm font-extrabold text-on-secondary-fixed hover:brightness-95"
                    >
                        Ganti Kode Token
                    </button>
                    <button
                        type="button"
                        @click="logoutToken()"
                        :disabled="loggingOut"
                        class="inline-flex min-h-12 cursor-pointer items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-4 text-sm font-bold text-rose-700 hover:bg-rose-100 disabled:opacity-60"
                    >
                        Keluar
                    </button>
                </div>
            </div>
        </template>
    </dialog>
</body>
</html>
