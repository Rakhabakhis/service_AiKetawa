@extends('layouts.app')

@section('title', 'AI Ketawa × Telkomsel — Hiburan & Jokes AI Harian')

@php
    $dailyList = is_array($dailyJokes ?? null) ? array_values($dailyJokes) : [];
    $quizList = is_array($quizzes ?? null) ? array_values($quizzes) : [];
    $categoryList = is_array($categories ?? null) ? array_values($categories) : [];
    $rawCategoryFeed = is_array($categoryJokesFeed ?? null) ? $categoryJokesFeed : [];

    $unlockedJokeIds = is_array($publicJokeQuota['unlocked_ids'] ?? null)
        ? array_map('intval', $publicJokeQuota['unlocked_ids'])
        : [];
    $unlockedCategoryIds = is_array($publicCategoryQuota['unlocked_ids'] ?? null)
        ? array_map('intval', $publicCategoryQuota['unlocked_ids'])
        : [];
    $hasActiveSession = $activeToken !== null;

    $categoryFeedMap = [];
    $defaultCategorySlug = '';
    foreach ($categoryList as $catItem) {
        $catId = (int) ($catItem['id'] ?? 0);
        $catSlug = (string) ($catItem['slug'] ?? '');
        $feedBucket = $rawCategoryFeed[$catId] ?? ['total' => 0, 'jokes' => []];
        $isCategoryUnlocked = $hasActiveSession || in_array($catId, $unlockedCategoryIds, true);

        $mappedJokes = $isCategoryUnlocked
            ? array_map(static function (array $item) use ($hasActiveSession, $unlockedJokeIds): array {
                $jokeId = (int) $item['id'];
                $detailUrl = route('jokes.show', ['slug' => $item['slug']]);
                $isUnlocked = $hasActiveSession || in_array($jokeId, $unlockedJokeIds, true);
                $fullContent = (string) $item['content'];

                return [
                    'id' => $jokeId,
                    'slug' => (string) $item['slug'],
                    'locked' => ! $isUnlocked,
                    'preview' => \Illuminate\Support\Str::limit($fullContent, 78, '...'),
                    'content' => $isUnlocked ? $fullContent : '',
                    'likes_count' => (int) ($item['likes_count'] ?? 0),
                    'liked' => false,
                    'detail_url' => $detailUrl,
                    'share_url' => $isUnlocked
                        ? ('https://wa.me/?text=' . urlencode($fullContent . "\n\nBaca jokes lainnya di AI Ketawa: " . $detailUrl))
                        : '',
                ];
            }, is_array($feedBucket['jokes'] ?? null) ? $feedBucket['jokes'] : [])
            : [];

        $categoryFeedMap[$catSlug] = [
            'id' => $catId,
            'name' => (string) ($catItem['name'] ?? ''),
            'slug' => $catSlug,
            'total' => (int) ($feedBucket['total'] ?? count($mappedJokes)),
            'total_likes' => (int) ($feedBucket['total_likes'] ?? 0),
            'url' => route('jokes.category', ['slug' => $catSlug]),
            'locked' => ! $isCategoryUnlocked,
            'jokes' => $mappedJokes,
        ];

        if ($defaultCategorySlug === '' && ($isCategoryUnlocked ? count($mappedJokes) > 0 : (int) ($feedBucket['total'] ?? 0) > 0)) {
            $defaultCategorySlug = $catSlug;
        }
    }
    if ($defaultCategorySlug === '' && ! empty($categoryList)) {
        $defaultCategorySlug = (string) ($categoryList[0]['slug'] ?? '');
    }

    $featuredJoke = $dailyList[0] ?? null;
    $extraDailyJokes = count($dailyList) > 1 ? array_slice($dailyList, 1) : [];

    $featuredQuiz = $quizList[0] ?? null;
    $secondaryQuizzes = count($quizList) > 1 ? array_slice($quizList, 1) : [];

    $chipStyles = [
        'receh' => ['bg' => 'bg-yellow-200 text-[#78350F]', 'icon' => 'smile'],
        'cinta' => ['bg' => 'bg-rose-100 text-[#881337]', 'icon' => 'heart'],
        'kantor' => ['bg' => 'bg-sky-100 text-[#0C4A6E]', 'icon' => 'briefcase'],
        'teman' => ['bg' => 'bg-green-100 text-[#14532D]', 'icon' => 'users'],
        'keluarga' => ['bg' => 'bg-purple-100 text-[#3B0764]', 'icon' => 'home'],
    ];

    $pastelCardThemes = [
        ['card' => 'bg-pastel-sky', 'icon_color' => 'text-primary', 'sub' => 'Bikin ngakak dadakan'],
        ['card' => 'bg-pastel-peach', 'icon_color' => 'text-tertiary-container', 'sub' => 'Baper tapi kocak'],
        ['card' => 'bg-pastel-lavender', 'icon_color' => 'text-primary-container', 'sub' => 'Relate sama deadline'],
        ['card' => 'bg-pastel-mint', 'icon_color' => 'text-primary', 'sub' => 'Cocok buat tongkrongan'],
        ['card' => 'bg-surface-container', 'icon_color' => 'text-primary', 'sub' => 'Hangat & penuh tawa'],
    ];
@endphp

@section('content')
    {{-- 1. Hero Banner + Pusat Tanya AI --}}
    <section
        id="tanya-ai-hero"
        class="relative overflow-hidden bg-gradient-to-br from-primary-container via-primary to-surface-tint text-on-primary px-4 pt-6 pb-7 rounded-b-2xl md:mx-auto md:mt-6 md:max-w-6xl md:rounded-3xl md:px-8 md:py-10 md:shadow-lg"
    >
        {{-- Local Hero Background Image (Non-CDN) --}}
        <img
            src="{{ $heroConfig['image_url'] ?? asset('images/hero-ketawa.jpg') }}"
            alt="Latar belakang AI Ketawa"
            fetchpriority="high"
            decoding="async"
            class="pointer-events-none absolute inset-0 z-0 h-full w-full object-cover select-none"
            style="opacity: {{ $heroConfig['image_opacity'] ?? '0.35' }};"
        >
        <div
            class="pointer-events-none absolute inset-0 z-0"
            style="background: linear-gradient(135deg, rgba(0, 35, 111, {{ $heroConfig['overlay_start'] ?? '0.75' }}) 0%, rgba(30, 58, 138, {{ $heroConfig['overlay_mid'] ?? '0.65' }}) 50%, rgba(0, 35, 111, {{ $heroConfig['overlay_end'] ?? '0.83' }}) 100%);"
        ></div>

        <div class="relative z-10 mx-auto max-w-6xl grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-center">
            <div class="lg:col-span-8">
                <h1 class="font-display text-[28px] leading-[36px] font-bold tracking-tight text-on-primary mb-2 md:text-4xl md:leading-[44px]">
                    {{ $heroConfig['title'] ?? 'Lagi Butuh Hiburan? Yuk, Ketawa Bareng AI!' }}
                </h1>
                <p class="text-sm leading-relaxed text-primary-fixed mb-5 md:text-base max-w-2xl">
                    {{ $heroConfig['subtitle'] ?? 'AI Ketawa siap menemani hari-harimu dengan jokes lucu, konten kocak, dan hiburan yang bikin senyum setiap saat.' }}
                </p>

                {{-- Interactive Tanya AI Prompt Bar --}}
                <form @submit.prevent="submitAiJoke()" class="mb-4">
                    <div class="flex items-center gap-2 rounded-full bg-surface-container-lowest p-1.5 pl-4 shadow-md ring-1 ring-white/20 transition-shadow focus-within:ring-2 focus-within:ring-secondary-container">
                        <label for="ai-prompt-input" class="sr-only">{{ $heroConfig['placeholder'] ?? 'Mau jokes tentang apa hari ini?' }}</label>
                        <input
                            id="ai-prompt-input"
                            name="prompt"
                            type="text"
                            x-model="prompt"
                            :maxlength="promptMaxLength"
                            required
                            placeholder="{{ $heroConfig['placeholder'] ?? 'Mau jokes tentang apa hari ini?' }}"
                            class="min-h-10 flex-1 border-0 bg-transparent p-0 text-sm text-on-surface placeholder:text-outline focus:ring-0 focus:outline-none focus-visible:outline-none md:text-base"
                        >
                        <button
                            type="submit"
                            :disabled="generating"
                            aria-label="Buat jokes dengan AI"
                            class="flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full bg-primary-container text-on-primary shadow-xs transition-transform hover:bg-primary active:scale-95 disabled:opacity-60"
                        >
                            <svg x-show="!generating" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                            </svg>
                            <svg x-show="generating" x-cloak class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                        </button>
                    </div>
                </form>

                {{-- Horizontal Scroll Mood / Category Chips --}}
                <div class="flex items-center gap-2 overflow-x-auto no-scrollbar px-1 py-1.5 -mx-1" role="group" aria-label="Pilih mood atau kategori jokes">
                    @foreach ($categoryList as $cat)
                        @php
                            $slug = strtolower((string) ($cat['slug'] ?? $cat['name']));
                            $style = $chipStyles[$slug] ?? ['bg' => 'bg-primary-fixed text-on-primary-fixed', 'icon' => 'smile'];
                            $catName = $cat['name'];
                        @endphp
                        <button
                            type="button"
                            @click="selectedMood = @js($catName); document.getElementById('ai-prompt-input')?.focus();"
                            :class="selectedMood === @js($catName) ? 'ring-2 ring-inset ring-secondary-container shadow-md' : 'opacity-95 hover:opacity-100'"
                            class="shrink-0 cursor-pointer inline-flex min-h-9 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition {{ $style['bg'] }}"
                        >
                            @if ($style['icon'] === 'heart')
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>
                            @elseif ($style['icon'] === 'briefcase')
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M2 20h20"/></svg>
                            @elseif ($style['icon'] === 'users')
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            @elseif ($style['icon'] === 'home')
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z"/></svg>
                            @else
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/></svg>
                            @endif
                            <span>{{ $catName }}</span>
                        </button>
                    @endforeach
                </div>

                {{-- Feedback / Hasil Tanya AI --}}
                <div role="status" aria-live="polite">
                    <p
                        x-show="aiError"
                        x-cloak
                        x-text="aiError"
                        class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-800 shadow-sm sm:text-sm"
                    ></p>
                </div>

                <div
                    x-show="jokeResult"
                    x-cloak
                    class="mt-4 rounded-2xl border border-white/60 bg-surface-container-lowest p-4 text-on-surface shadow-lg"
                >
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-secondary-fixed px-2.5 py-0.5 text-[11px] font-bold text-on-secondary-fixed">
                            <span>Hasil Tanya AI</span>
                            <span x-text="`• ${selectedMood}`"></span>
                        </span>
                        <span class="text-xs font-bold text-primary tabular-nums" x-show="token" x-text="`Sisa kuota: ${token?.remaining_uses}/${token?.max_uses}`"></span>
                    </div>
                    <p class="whitespace-pre-line text-sm font-semibold leading-relaxed text-on-surface sm:text-base" x-text="jokeResult"></p>
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-outline-variant/30 pt-3">
                        <a
                            :href="whatsappShareUrl(jokeResult)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-primary-fixed px-3 py-1.5 text-xs font-bold text-primary transition hover:bg-primary-fixed/80"
                        >
                            <span>Bagikan ke WhatsApp</span>
                        </a>
                        <button
                            type="button"
                            @click="jokeResult = null; prompt = ''; document.getElementById('ai-prompt-input')?.focus();"
                            class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-surface-container-low px-3 py-1.5 text-xs font-semibold text-on-surface-variant hover:bg-surface-container"
                        >
                            Tanya Lagi
                        </button>
                    </div>
                </div>

                {{-- Riwayat Jokes AI Persisten (Redis per Subscriber / Token) --}}
                <div x-show="aiHistory.length > 0" x-cloak class="mt-3">
                    <button
                        type="button"
                        @click="historyOpen = !historyOpen"
                        class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3.5 py-1.5 text-xs font-bold text-white backdrop-blur-xs transition hover:bg-white/25"
                    >
                        <span>🕒 Riwayat Jokes AI Saya (<span x-text="aiHistory.length"></span>)</span>
                        <span x-text="historyOpen ? '▲' : '▼'" class="text-[10px] text-secondary-container"></span>
                    </button>

                    <div
                        x-show="historyOpen"
                        x-cloak
                        class="mt-2.5 max-h-72 space-y-2 overflow-y-auto rounded-2xl border border-white/40 bg-surface-container-lowest p-3.5 text-on-surface shadow-lg"
                    >
                        <div class="flex items-center justify-between border-b border-outline-variant/25 pb-2">
                            <span class="text-xs font-bold text-primary">Tersimpan aman meski berganti token / tutup hasil</span>
                            <button type="button" @click="historyOpen = false" class="cursor-pointer text-xs font-semibold text-on-surface-variant hover:text-primary">Tutup</button>
                        </div>
                        <template x-for="item in aiHistory" :key="item.id">
                            <article class="rounded-xl border border-outline-variant/35 bg-surface-container-low/50 p-3">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <span class="truncate text-xs font-bold text-primary" x-text="item.prompt"></span>
                                    <span class="shrink-0 rounded-full bg-secondary-fixed px-2 py-0.5 text-[10px] font-bold text-on-secondary-fixed" x-text="item.category || 'Umum'"></span>
                                </div>
                                <p class="whitespace-pre-line text-xs leading-relaxed text-on-surface" x-text="item.joke"></p>
                                <div class="mt-2 flex items-center justify-between text-[11px] text-on-surface-variant">
                                    <span x-text="item.token_code ? `Token: ${item.token_code}` : ''"></span>
                                    <div class="flex items-center gap-2">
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
                                            class="cursor-pointer rounded-lg bg-primary-fixed px-2.5 py-1 font-bold text-primary hover:brightness-95"
                                        >
                                            Tampilkan
                                        </button>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Desktop Session Status Panel --}}
            <div class="hidden lg:block lg:col-span-4">
                <div class="rounded-2xl border border-white/25 bg-white/10 p-5 backdrop-blur-md shadow-md">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-secondary-container">Status Sesi AI</span>
                        <template x-if="token">
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold tabular-nums"
                                :class="token.remaining_uses > 0 ? 'bg-pastel-mint text-green-900' : 'bg-secondary-fixed text-on-secondary-fixed'"
                                x-text="token.remaining_uses > 0 ? `Aktif • ${token.remaining_uses}/${token.max_uses}` : `Konten Aktif • AI 0/${token.max_uses}`"
                            ></span>
                        </template>
                        <template x-if="!token">
                            <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[11px] font-bold text-white">Belum Aktif</span>
                        </template>
                    </div>
                    <p class="text-xs leading-relaxed text-primary-fixed mb-3">
                        Mood terpilih: <strong class="text-white" x-text="selectedMood"></strong>. Jika AI gagal merespons atau terblokir filter keamanan, kuota Anda tidak terpotong.
                    </p>
                    <template x-if="token && token.expires_at">
                        <p class="mb-3 text-[11px] font-semibold text-blue-100">
                            Berlaku s/d <span class="font-bold text-white" x-text="formatExpiry(token.expires_at)"></span>
                        </p>
                    </template>
                    <template x-if="leaderboardSummary">
                        <div class="mb-3 flex items-center justify-between rounded-xl border border-white/20 bg-white/10 px-3 py-2 text-xs text-white">
                            <span>Peringkat Bulan Ini</span>
                            <span class="font-extrabold text-secondary-container tabular-nums" x-text="`#${leaderboardSummary.rank} • ${leaderboardSummary.total_points} poin`"></span>
                        </div>
                    </template>
                    <button
                        type="button"
                        @click="token ? openStatusModal() : openTokenModal()"
                        class="w-full cursor-pointer rounded-xl bg-secondary-container px-4 py-2.5 text-xs font-extrabold text-on-secondary-fixed shadow-xs transition hover:brightness-95 active:scale-95"
                        x-text="token ? 'Lihat Detail Token' : 'Masukkan Kode Token'"
                    ></button>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Jokes Hari Ini + Kategori Scroll --}}
    <section class="mx-auto max-w-6xl px-4 py-6 sm:px-6" id="jokes-hari-ini">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-xl font-bold text-on-surface">🔥 Jokes Hari Ini</h2>
            <a href="{{ route('jokes.index') }}" class="inline-flex items-center gap-0.5 text-xs font-bold text-primary hover:underline">
                <span>Lihat semua</span>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>

        @if ($featuredJoke)
            <div class="grid grid-cols-1 gap-4 {{ count($extraDailyJokes) > 0 ? 'lg:grid-cols-12' : '' }} mb-5">
                {{-- Featured Joke Card --}}
                <article class="{{ count($extraDailyJokes) > 0 ? 'lg:col-span-7' : '' }} rounded-xl border border-outline-variant/40 bg-surface-container-lowest p-5 ambient-shadow">
                    <div class="flex items-center justify-between mb-3">
                        <span class="rounded-full bg-secondary-fixed px-3 py-1 text-[11px] font-bold text-on-secondary-fixed">
                            Jokes Hari ini @if(!empty($featuredJoke['category'])) • {{ $featuredJoke['category'] }} @endif
                        </span>
                        <svg class="h-5 w-5 text-secondary" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 2l2.1 5.9L20 10l-5.9 2.1L12 18l-2.1-5.9L4 10l5.9-2.1L12 2z"/>
                        </svg>
                    </div>

                    <p class="whitespace-pre-line text-base font-semibold leading-relaxed text-on-surface mb-4">
                        "{{ $featuredJoke['content'] }}"
                    </p>

                    <div class="flex items-center justify-between border-t border-outline-variant/30 pt-3">
                        <button
                            type="button"
                            x-data="jokeLikeButton({{ $featuredJoke['id'] }}, {{ $featuredJoke['likes_count'] }})"
                            @click="toggleLike()"
                            :aria-pressed="liked"
                            class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-bold transition"
                            :class="liked ? 'bg-secondary-fixed text-on-secondary-fixed' : 'text-on-surface-variant hover:bg-surface-container-low'"
                        >
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3Zm3 11h6.5a2 2 0 0 0 1.94-1.52l1.2-5A2 2 0 0 0 17.7 12H13V6.5a2.5 2.5 0 0 0-2.5-2.5L7 10v11Z"/>
                            </svg>
                            <span x-text="`${count} suka`"></span>
                        </button>

                        <div class="flex items-center gap-2">
                            <a
                                href="{{ route('jokes.show', ['slug' => $featuredJoke['slug']]) }}"
                                class="text-xs font-semibold text-on-surface-variant hover:text-primary px-2 py-1"
                            >
                                Detail
                            </a>
                            <a
                                href="https://wa.me/?text={{ urlencode($featuredJoke['content'] . "\n\nBaca jokes lainnya di AI Ketawa: " . route('jokes.show', ['slug' => $featuredJoke['slug']])) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-primary-fixed px-3.5 py-1.5 text-xs font-bold text-primary transition hover:brightness-95 active:scale-95"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
                                    <path d="m8.59 13.51 6.83 3.98m-.01-10.98-6.82 3.98"/>
                                </svg>
                                <span>Bagikan</span>
                            </a>
                        </div>
                    </div>
                </article>

                @if (count($extraDailyJokes) > 0)
                    <div class="lg:col-span-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1">
                        @foreach (array_slice($extraDailyJokes, 0, 2) as $extraJoke)
                            <article class="flex flex-col justify-between rounded-xl border border-outline-variant/40 bg-surface-container-lowest p-4 shadow-xs">
                                <div>
                                    <span class="inline-block rounded-full bg-surface-container px-2.5 py-0.5 text-[11px] font-bold text-primary">
                                        {{ $extraJoke['category'] ?? 'Umum' }}
                                    </span>
                                    <p class="mt-2 line-clamp-3 text-sm font-medium leading-relaxed text-on-surface">{{ $extraJoke['content'] }}</p>
                                </div>
                                <div class="mt-3 flex items-center justify-between text-xs font-semibold text-on-surface-variant">
                                    <span>{{ $extraJoke['likes_count'] }} suka</span>
                                    <a href="{{ route('jokes.show', ['slug' => $extraJoke['slug']]) }}" class="font-bold text-primary hover:underline">Baca selengkapnya &rarr;</a>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <div class="mb-5 rounded-xl border border-dashed border-outline-variant bg-surface-container-lowest p-5 text-sm text-on-surface-variant">
                Belum ada jokes hari ini yang ditayangkan. Admin dapat menambahkannya melalui CMS Filament.
            </div>
        @endif

        {{-- Category Pastel Cards + Inline Interactive Category Jokes Feed --}}
        <div
            x-data="{
                activeCatSlug: @js($defaultCategorySlug),
                categoryFeed: @js($categoryFeedMap),
                switchingCat: false,
                get activeCategory() {
                    return this.categoryFeed[this.activeCatSlug] || null;
                },
                async switchCategory(catSlug) {
                    const target = this.categoryFeed[catSlug];
                    if (!target) return;
                    if (!target.locked || this.token) {
                        this.activeCatSlug = catSlug;
                        return;
                    }
                    if (this.switchingCat) return;
                    this.switchingCat = true;
                    try {
                        const res = await fetch('/api/public/categories/' + encodeURIComponent(catSlug) + '/unlock', {
                            method: 'POST',
                            headers: { Accept: 'application/json' },
                            credentials: 'same-origin'
                        });
                        const data = await res.json();
                        if (data.category_quota) {
                            this.publicCategoryQuota = data.category_quota;
                        }
                        if (!res.ok) {
                            this.openPremiumModal('category_limit');
                            return;
                        }
                        if (data.category) {
                            this.categoryFeed[catSlug] = {
                                ...target,
                                ...data.category,
                                locked: false,
                            };
                        }
                        this.activeCatSlug = catSlug;
                    } catch (_) {
                        this.openPremiumModal('category_limit');
                    } finally {
                        this.switchingCat = false;
                    }
                },
                async toggleFeedLike(item) {
                    if (!item || item._liking) return;
                    item._liking = true;
                    try {
                        const csrf = document.querySelector('meta[name=csrf-token]')?.content || '';
                        const res = await fetch('/api/jokes/' + item.id + '/like', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf
                            },
                            credentials: 'same-origin'
                        });
                        if (res.ok) {
                            const data = await res.json();
                            item.likes_count = Number(data.likes_count ?? item.likes_count);
                            item.liked = true;
                        }
                    } catch (_) {
                    } finally {
                        item._liking = false;
                    }
                }
            }"
        >
            {{-- Category Pastel Cards (Mobile horizontal scroll, Desktop 5-col grid) --}}
            <div class="flex gap-3 overflow-x-auto no-scrollbar px-1 py-1.5 -mx-1 md:mx-0 md:p-0 md:grid md:grid-cols-5 md:overflow-visible">
                @foreach ($categoryList as $idx => $cat)
                    @php
                        $theme = $pastelCardThemes[$idx % count($pastelCardThemes)];
                        $catSlug = (string) ($cat['slug'] ?? '');
                        $catData = $categoryFeedMap[$catSlug] ?? ['total' => 0, 'jokes' => []];
                        $catTotal = (int) ($catData['total'] ?? 0);
                        $firstJoke = $catData['jokes'][0] ?? null;
                        $latestSnippet = $firstJoke ? (($firstJoke['content'] ?? '') ?: ($firstJoke['preview'] ?? null)) : null;
                    @endphp
                    <button
                        type="button"
                        @click="switchCategory(@js($catSlug))"
                        :aria-pressed="activeCatSlug === @js($catSlug)"
                        :class="activeCatSlug === @js($catSlug) ? 'ring-2 ring-inset ring-primary shadow-sm' : 'opacity-95 hover:opacity-100'"
                        class="w-40 shrink-0 cursor-pointer rounded-xl p-4 text-left flex flex-col justify-between transition hover:-translate-y-0.5 active:scale-95 md:w-auto {{ $theme['card'] }}"
                    >
                        <div class="mb-2.5 flex items-center justify-between gap-2">
                            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-surface-container-lowest shadow-2xs">
                                @if (!empty($cat['image_path']))
                                    <img src="{{ asset('storage/' . $cat['image_path']) }}" alt="{{ $cat['name'] }}" class="h-6 w-6 rounded object-cover">
                                @else
                                    <svg class="h-5 w-5 {{ $theme['icon_color'] }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/>
                                    </svg>
                                @endif
                            </div>
                            <div class="flex items-center gap-1">
                                <span x-show="!token && categoryFeed[@js($catSlug)]?.locked" class="rounded-full bg-white/80 px-1.5 py-0.5 text-[10px]" title="Terkunci di mode gratis">🔒</span>
                                @if ($catTotal > 0)
                                    <span class="rounded-full bg-white/80 px-2 py-0.5 text-[10px] font-bold text-primary tabular-nums">{{ $catTotal }}</span>
                                @endif
                            </div>
                        </div>
                        <div>
                            <h3 class="font-display text-sm font-bold text-on-surface mb-0.5">Jokes {{ $cat['name'] }}</h3>
                            @if ($latestSnippet)
                                <p class="text-[11px] leading-snug text-on-surface-variant line-clamp-2">{{ \Illuminate\Support\Str::limit($latestSnippet, 48) }}</p>
                            @else
                                <p class="text-xs text-on-surface-variant">{{ $theme['sub'] }}</p>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>

            {{-- Panel Daftar Jokes Per Kategori (Zero-request instant switch via cached feed) --}}
            <div x-show="activeCategory" class="mt-4 rounded-2xl border border-outline-variant/40 bg-surface-container-lowest p-4 shadow-xs sm:p-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-outline-variant/25 pb-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-display text-base font-bold text-on-surface" x-text="activeCategory ? `Jokes ${activeCategory.name}` : 'Jokes Kategori'"></h3>
                        <span
                            x-show="activeCategory && activeCategory.total > 0"
                            class="rounded-full bg-primary-fixed px-2.5 py-0.5 text-[11px] font-bold text-primary tabular-nums"
                            x-text="activeCategory ? `${activeCategory.total} jokes` : ''"
                        ></span>
                        <template x-if="!token && publicCategoryQuota">
                            <button
                                type="button"
                                @click="openPremiumModal('category_limit')"
                                class="cursor-pointer rounded-full bg-primary-fixed px-2.5 py-0.5 text-[11px] font-bold text-primary hover:brightness-95 tabular-nums"
                                x-text="publicCategoryQuota.remaining > 0 ? `Sisa ${publicCategoryQuota.remaining}/${publicCategoryQuota.limit} kategori` : `Kategori ${publicCategoryQuota.limit}/${publicCategoryQuota.limit} terpakai`"
                            ></button>
                        </template>
                        <template x-if="!token && publicJokeQuota">
                            <button
                                type="button"
                                @click="openPremiumModal()"
                                class="cursor-pointer rounded-full bg-secondary-fixed px-2.5 py-0.5 text-[11px] font-bold text-on-secondary-fixed hover:brightness-95 tabular-nums"
                                x-text="publicJokeQuota.remaining > 0 ? `Sisa ${publicJokeQuota.remaining}/${publicJokeQuota.limit} baca gratis` : 'Kuota baca habis • Upgrade'"
                            ></button>
                        </template>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            @click="if (activeCategory) { selectedMood = activeCategory.name; document.getElementById('ai-prompt-input')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => document.getElementById('ai-prompt-input')?.focus(), 250); }"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-secondary-fixed px-2.5 py-1 text-[11px] font-bold text-on-secondary-fixed transition hover:brightness-95"
                        >
                            <span>✨ Tanya AI Topik Ini</span>
                        </button>
                        <a
                            :href="activeCategory ? activeCategory.url : '#favorit'"
                            class="inline-flex items-center gap-0.5 text-xs font-bold text-primary hover:underline"
                        >
                            <span>Lihat semua</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                        </a>
                    </div>
                </div>

                <template x-if="activeCategory && activeCategory.jokes.length > 0">
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <template x-for="item in activeCategory.jokes" :key="item.slug">
                            <article class="flex flex-col justify-between rounded-xl border border-outline-variant/35 bg-surface-container-low/55 p-4 transition hover:border-primary/35">
                                <template x-if="item.locked">
                                    <div>
                                        <p class="text-sm font-medium leading-relaxed text-on-surface-variant" x-text="'\u201C' + item.preview + '\u201D'"></p>
                                        <div class="mt-3 flex items-center justify-between border-t border-outline-variant/25 pt-2.5">
                                            <span class="text-[11px] font-semibold text-on-surface-variant tabular-nums" x-text="`${item.likes_count} suka`"></span>
                                            <button
                                                type="button"
                                                @click="unlockPublicJoke(item)"
                                                :disabled="item._unlocking"
                                                class="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg bg-primary px-3 py-1 text-xs font-bold text-white transition hover:bg-primary-container active:scale-95 disabled:opacity-60"
                                            >
                                                <span x-text="item._unlocking ? 'Membuka...' : 'Baca Selengkapnya'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="!item.locked">
                                    <div class="flex flex-col justify-between h-full">
                                        <p class="whitespace-pre-line text-sm font-medium leading-relaxed text-on-surface" x-text="'\u201C' + item.content + '\u201D'"></p>

                                        <div class="mt-3 flex items-center justify-between border-t border-outline-variant/25 pt-2.5">
                                            <button
                                                type="button"
                                                @click="toggleFeedLike(item)"
                                                :aria-pressed="item.liked"
                                                class="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-bold transition"
                                                :class="item.liked ? 'bg-secondary-fixed text-on-secondary-fixed' : 'text-on-surface-variant hover:bg-white'"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3Zm3 11h6.5a2 2 0 0 0 1.94-1.52l1.2-5A2 2 0 0 0 17.7 12H13V6.5a2.5 2.5 0 0 0-2.5-2.5L7 10v11Z"/>
                                                </svg>
                                                <span class="tabular-nums" x-text="`${item.likes_count} suka`"></span>
                                            </button>

                                            <div class="flex items-center gap-2">
                                                <a :href="item.detail_url" class="px-2 py-1 text-xs font-semibold text-on-surface-variant hover:text-primary">Detail</a>
                                                <a
                                                    :href="item.share_url"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex min-h-8 items-center rounded-lg bg-primary-fixed px-2.5 py-1 text-xs font-bold text-primary transition hover:brightness-95"
                                                >
                                                    Bagikan
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </article>
                        </template>
                    </div>
                </template>

                <template x-if="activeCategory && activeCategory.locked">
                    <div class="rounded-xl border border-dashed border-outline-variant/70 bg-surface-container-low/50 p-5 text-center space-y-3">
                        <p class="text-sm font-bold text-primary">Kategori Terkunci di Mode Publik</p>
                        <p class="text-xs text-on-surface-variant">Aktifkan paket atau masukkan kode token untuk membuka seluruh kategori &amp; jokes sepuasnya.</p>
                        <div class="flex flex-wrap justify-center gap-2">
                            <button type="button" @click="openPremiumModal('category_limit')" class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-[#E1062C] px-4 text-xs font-extrabold text-white">Lihat Paket Premium</button>
                            <button type="button" @click="openTokenModal()" class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-primary px-4 text-xs font-bold text-white">Masukkan Token</button>
                        </div>
                    </div>
                </template>

                <template x-if="activeCategory && !activeCategory.locked && activeCategory.jokes.length === 0">
                    <div class="rounded-xl border border-dashed border-outline-variant/70 bg-surface-container-low/40 p-4 text-center text-xs text-on-surface-variant">
                        Belum ada jokes terbit pada kategori <strong x-text="activeCategory.name"></strong>. Klik <strong>Tanya AI Topik Ini</strong> atau tunggu jadwal auto-generate harian!
                    </div>
                </template>
            </div>
        </div>
    </section>

    {{-- 3. Hook & Teaser Challenge Kuis (Detail lengkap ada di halaman /kuis) --}}
    @if ($homeQuizHook['enabled'] ?? true)
        @php
            $previewLimit = max(0, min(3, (int) ($homeQuizHook['preview_count'] ?? 2)));
            $completedMap = is_array($completedQuizMap ?? null) ? $completedQuizMap : [];

            $orderedQuizzes = $quizList;
            if ($activeToken !== null && count($orderedQuizzes) > 1) {
                usort($orderedQuizzes, static function (array $a, array $b) use ($completedMap): int {
                    $aDone = isset($completedMap[$a['id']]) ? 1 : 0;
                    $bDone = isset($completedMap[$b['id']]) ? 1 : 0;

                    return $aDone <=> $bDone;
                });
            }

            $teaserQuizzes = $previewLimit > 0 ? array_slice($orderedQuizzes, 0, $previewLimit) : [];
            $totalQuizPackages = count($quizList);
            $completedPackagesCount = 0;
            $remainingPoints = 0;
            $totalPossiblePoints = 0;
            foreach ($quizList as $qItem) {
                $qMax = max(1, (int) ($qItem['questions_count'] ?? 0)) * max(1, (int) ($qItem['points_per_correct'] ?? 1));
                $totalPossiblePoints += $qMax;
                if (isset($completedMap[$qItem['id']])) {
                    $completedPackagesCount++;
                } else {
                    $remainingPoints += $qMax;
                }
            }
            $remainingPackagesCount = max(0, $totalQuizPackages - $completedPackagesCount);
        @endphp
        <section class="bg-surface-container-low py-6" id="kuis">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="rounded-2xl border border-outline-variant/45 bg-surface-container-lowest p-4 shadow-xs sm:p-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="mb-2 flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full bg-secondary-fixed px-3 py-1 text-[11px] font-extrabold text-on-secondary-fixed">
                                    {{ $homeQuizHook['badge'] ?? '🏆 Challenge Berhadiah Poin' }}
                                </span>
                                @if ($totalQuizPackages > 0)
                                    <span class="inline-flex items-center rounded-full bg-pastel-mint px-2.5 py-1 text-[11px] font-bold text-green-900 tabular-nums">
                                        @if ($activeToken !== null)
                                            {{ $remainingPackagesCount > 0 ? "{$remainingPackagesCount} Paket Belum Dikerjakan • Sisa +{$remainingPoints} Poin" : "{$totalQuizPackages} Paket Selesai" }}
                                        @else
                                            {{ $totalQuizPackages }} Paket Tersedia • Total +{{ $totalPossiblePoints }} Poin
                                        @endif
                                    </span>
                                @endif
                            </div>
                            <h2 class="font-display text-xl font-bold text-on-surface sm:text-2xl">
                                {{ $homeQuizHook['title'] ?? 'Uji Wawasan & Kumpulkan Poin Leaderboard!' }}
                            </h2>
                            <p class="mt-1 text-xs leading-relaxed text-on-surface-variant sm:text-sm">
                                {{ $homeQuizHook['subtitle'] ?? 'Pilih paket Challenge seru. Setiap jawaban benar langsung menjadi poin Leaderboard (tanpa potong kuota AI).' }}
                            </p>
                        </div>

                        <a
                            href="{{ route('quizzes.index') }}"
                            class="hidden shrink-0 items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-xs font-extrabold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95 sm:inline-flex"
                        >
                            <span>{{ $homeQuizHook['cta_label'] ?? 'Lihat Semua Paket Challenge Kuis' }} ({{ $totalQuizPackages }})</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                            </svg>
                        </a>
                    </div>

                    @if (count($teaserQuizzes) > 0)
                        <div class="mt-4 grid grid-cols-1 gap-3 {{ count($teaserQuizzes) === 1 ? '' : (count($teaserQuizzes) === 2 ? 'md:grid-cols-2' : 'md:grid-cols-3') }}">
                            @foreach ($teaserQuizzes as $qIdx => $quiz)
                                @php
                                    $needsToken = ($quizRequiresToken ?? true) || ! $quiz['is_public'];
                                    $isLocked = $needsToken && $activeToken === null;
                                    $perCorrect = max(1, (int) ($quiz['points_per_correct'] ?? 1));
                                    $maxPts = max(1, (int) ($quiz['questions_count'] ?? 0)) * $perCorrect;
                                    $done = $completedMap[$quiz['id']] ?? null;
                                    $accentBg = match ($qIdx % 3) {
                                        0 => 'bg-pastel-sky text-primary',
                                        1 => 'bg-pastel-peach text-tertiary-container',
                                        default => 'bg-pastel-lavender text-primary-container',
                                    };
                                @endphp
                                <a
                                    href="{{ route('quizzes.play', ['slug' => $quiz['slug']]) }}"
                                    @if ($isLocked) @click.prevent="openPremiumModal('quiz_locked')" @endif
                                    class="group flex items-center justify-between gap-3 rounded-xl border border-outline-variant/40 bg-surface-container-low/55 p-3.5 transition hover:-translate-y-0.5 hover:border-primary/40 hover:bg-white active:scale-95"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $accentBg }}">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3m.08 4h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/>
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="mb-0.5 flex flex-wrap items-center gap-1.5">
                                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-primary">
                                                    {{ $quiz['theme'] ?: $quiz['quiz_type_label'] }}
                                                </span>
                                                @if ($done)
                                                    <span class="text-[10px] font-extrabold text-green-800">✅ {{ $done['correct_count'] }}/{{ $done['total_questions'] }}</span>
                                                @elseif ($isLocked)
                                                    <span class="text-[10px] font-semibold text-on-surface-variant">🔒 Token</span>
                                                @endif
                                            </div>
                                            <h3 class="truncate font-display text-sm font-bold text-on-surface group-hover:text-primary">{{ $quiz['title'] }}</h3>
                                            <p class="text-[11px] text-on-surface-variant tabular-nums">
                                                {{ $quiz['questions_count'] }} Soal •
                                                @if ($done)
                                                    <span class="font-bold text-green-800">+{{ $done['points_awarded'] }} Poin diraih</span>
                                                @else
                                                    <span class="font-bold text-primary">+{{ $maxPts }} Poin</span>
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-primary shadow-2xs transition group-hover:bg-primary group-hover:text-white">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/>
                                        </svg>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @elseif ($totalQuizPackages === 0)
                        <div class="mt-4 rounded-xl border border-dashed border-outline-variant bg-surface-container-low/40 p-4 text-xs text-on-surface-variant">
                            Paket Challenge kuis segera hadir. Cek kembali atau lihat halaman Kuis!
                        </div>
                    @endif

                    <a
                        href="{{ route('quizzes.index') }}"
                        class="mt-4 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary-container px-4 py-2.5 text-xs font-extrabold text-on-primary shadow-xs transition hover:bg-primary active:scale-95 sm:hidden"
                    >
                        <span>{{ $homeQuizHook['cta_label'] ?? 'Lihat Semua Paket Challenge Kuis' }} ({{ $totalQuizPackages }})</span>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                        </svg>
                    </a>
                </div>
            </div>
        </section>
    @endif

    {{-- 4. Konten Favorit Pengguna --}}
    <section class="mx-auto max-w-6xl px-4 py-6 sm:px-6" id="favorit">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-xl font-bold text-on-surface">❤️ Konten Favorit Pengguna</h2>
            <a href="{{ route('jokes.favorites') }}" class="inline-flex items-center gap-0.5 text-xs font-bold text-primary hover:underline">
                <span>Lihat semua</span>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-5 md:gap-4">
            @foreach ($categoryList as $idx => $cat)
                @php
                    $theme = $pastelCardThemes[$idx % count($pastelCardThemes)];
                    $catSlug = (string) ($cat['slug'] ?? '');
                    $catTotal = (int) ($categoryFeedMap[$catSlug]['total'] ?? 0);
                    $catLikes = (int) ($categoryFeedMap[$catSlug]['total_likes'] ?? 0);
                    $catSub = $catTotal > 0
                        ? number_format($catLikes, 0, ',', '.') . " suka • {$catTotal} jokes"
                        : $theme['sub'];
                    $isLastWideOnMobile = $idx === 4 && count($categoryList) === 5;
                @endphp
                @if ($isLastWideOnMobile)
                    <a
                        href="{{ route('jokes.category', ['slug' => $catSlug]) }}"
                        class="col-span-2 md:col-span-1 rounded-xl bg-surface-container p-3.5 text-left flex items-center justify-between md:flex-col md:items-start transition hover:-translate-y-0.5 active:scale-95"
                    >
                        <div class="flex items-center gap-3 md:block">
                            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-surface-container-lowest md:mb-2">
                                <svg class="h-5 w-5 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-display text-sm font-bold text-on-surface">Jokes {{ $cat['name'] }}</h3>
                                <p class="text-[11px] text-on-surface-variant">{{ $catSub }}</p>
                            </div>
                        </div>
                        <svg class="h-5 w-5 text-on-surface-variant md:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                    </a>
                @else
                    <a
                        href="{{ route('jokes.category', ['slug' => $catSlug]) }}"
                        class="block rounded-xl p-3.5 text-left transition hover:-translate-y-0.5 active:scale-95 {{ $theme['card'] }}"
                    >
                        <svg class="mb-2 block h-5 w-5 {{ $theme['icon_color'] }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/>
                        </svg>
                        <h3 class="font-display text-sm font-bold text-on-surface">Jokes {{ $cat['name'] }}</h3>
                        <p class="mt-1 text-[11px] text-on-surface-variant">{{ $catSub }}</p>
                    </a>
                @endif
            @endforeach
        </div>
    </section>

    {{-- 5. Leaderboard Sobat Ketawa (Terbuka untuk Publik, Privasi Nickname) --}}
    @if ($leaderboardEnabled)
        <section
            id="leaderboard"
            class="mx-auto max-w-6xl px-4 pb-6 pt-2 sm:px-6"
            x-data="{
                entries: @js($leaderboardEntries),
                myRank: @js($myLeaderboardRank),
                period: @js($leaderboardPeriod),
                totalParticipants: {{ (int) ($leaderboardParticipants ?? 0) }},
                async reloadLeaderboard() {
                    try {
                        const res = await fetch('/api/leaderboard', {
                            headers: { Accept: 'application/json' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (Array.isArray(data.entries)) this.entries = data.entries;
                        if (data.total_participants !== undefined) this.totalParticipants = Number(data.total_participants);
                        this.myRank = data.my_rank ?? this.myRank;
                    } catch (_) {}
                }
            }"
            @aiketawa:leaderboard-updated.window="reloadLeaderboard()"
        >
            <div class="rounded-2xl border border-outline-variant/40 bg-surface-container-lowest p-4 shadow-xs sm:p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-outline-variant/25 pb-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-on-surface sm:text-xl">🏅 Leaderboard Sobat Ketawa</h2>
                        <p class="text-xs text-on-surface-variant">Peringkat peserta aktif bulan ini menggunakan nickname aman (lintas semua token).</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span x-show="totalParticipants > 0" class="rounded-full bg-surface-container px-2.5 py-1 text-[11px] font-bold text-on-surface-variant tabular-nums" x-text="`${totalParticipants} peserta`"></span>
                        <span class="rounded-full bg-primary-fixed px-3 py-1 text-[11px] font-bold text-primary tabular-nums" x-text="`Periode ${period}`"></span>
                    </div>
                </div>

                {{-- Peringkat User Aktif --}}
                <template x-if="myRank">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-secondary-container/70 bg-secondary-fixed/45 px-4 py-3 text-xs sm:text-sm">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-primary text-xs font-extrabold text-white tabular-nums" x-text="`#${myRank.rank}`"></span>
                            <div>
                                <p class="font-bold text-on-surface">Peringkat Kamu (<span class="text-primary" x-text="myRank.display_name"></span>)</p>
                                <p class="text-[11px] text-on-surface-variant" x-text="`${myRank.ai_prompts_count} Tanya AI • ${myRank.tokens_activated_count} Token • ${myRank.quizzes_completed_count} Kuis`"></p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <button
                                type="button"
                                @click="openStatusModal()"
                                class="cursor-pointer rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-primary shadow-2xs hover:bg-surface-container-low"
                            >
                                Ubah Nickname
                            </button>
                            <span class="font-display text-base font-extrabold text-primary tabular-nums" x-text="`${myRank.total_points} pts`"></span>
                        </div>
                    </div>
                </template>

                {{-- Banner Ajakan & Iming-Iming Konversi untuk Pengunjung Publik --}}
                @if (!empty($leaderboardPromo['enabled']))
                    <template x-if="!myRank">
                        <div class="mb-4 rounded-2xl bg-gradient-to-r from-[#0B2161] to-[#1e3a8a] p-4 text-white shadow-sm">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="space-y-1.5">
                                    <span class="inline-block rounded-full bg-[#FED01B] px-2.5 py-0.5 text-[10px] font-extrabold text-[#131b2e]">
                                        {{ $leaderboardPromo['badge'] }}
                                    </span>
                                    <h3 class="font-display text-sm font-extrabold text-white sm:text-base">
                                        {{ $leaderboardPromo['title'] }}
                                    </h3>
                                    <p class="text-xs leading-relaxed text-blue-100">
                                        {{ $leaderboardPromo['description'] }}
                                    </p>
                                    <div class="flex flex-wrap gap-1.5 pt-1 text-[10px] font-bold text-[#FFE083]">
                                        <span class="rounded bg-white/10 px-2 py-0.5">+{{ (int) config('aiketawa.leaderboard.points_per_token_issue', 25) }} Aktivasi Paket</span>
                                        <span class="rounded bg-white/10 px-2 py-0.5">+{{ (int) config('aiketawa.leaderboard.points_per_quiz', 15) }} Kuis</span>
                                        <span class="rounded bg-white/10 px-2 py-0.5">+{{ (int) config('aiketawa.leaderboard.points_per_ai_joke', 10) }} Tanya AI</span>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                                    <button
                                        type="button"
                                        @click="openPremiumModal()"
                                        class="inline-flex min-h-10 cursor-pointer items-center justify-center rounded-full bg-[#E1062C] px-4 text-xs font-extrabold text-white shadow-sm transition hover:bg-[#b80523] active:scale-95"
                                    >
                                        {{ $leaderboardPromo['cta_label'] }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="openTokenModal()"
                                        class="cursor-pointer text-[11px] font-bold text-[#FED01B] hover:underline"
                                    >
                                        Sudah punya token? Masukkan kode →
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                @endif

                <template x-if="entries.length > 0">
                    <div class="space-y-2">
                        <template x-for="row in entries" :key="`${row.rank}-${row.display_name}`">
                            <div
                                class="flex items-center justify-between rounded-xl border px-3.5 py-2.5 text-xs sm:text-sm"
                                :class="row.is_me ? 'border-primary/40 bg-primary-fixed/35 font-semibold' : 'border-outline-variant/30 bg-surface-container-low/45'"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span
                                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-extrabold tabular-nums"
                                        :class="row.rank === 1 ? 'bg-secondary-container text-on-secondary-fixed' : (row.rank <= 3 ? 'bg-primary text-white' : 'bg-white text-on-surface-variant border border-outline-variant/50')"
                                        x-text="row.rank === 1 ? '🥇' : (row.rank === 2 ? '🥈' : (row.rank === 3 ? '🥉' : row.rank))"
                                    ></span>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="truncate font-bold text-on-surface" x-text="row.display_name"></span>
                                            <span x-show="row.is_me" class="rounded bg-primary px-1.5 py-0.5 text-[10px] font-bold text-white">Kamu</span>
                                        </div>
                                        <p class="text-[11px] text-on-surface-variant" x-text="`${row.ai_prompts_count} AI • ${row.quizzes_completed_count} Kuis`"></p>
                                    </div>
                                </div>
                                <span class="shrink-0 font-display font-extrabold text-primary tabular-nums" x-text="`${row.total_points} pts`"></span>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="entries.length === 0">
                    <div class="rounded-xl border border-dashed border-outline-variant/70 bg-surface-container-low/40 p-4 text-center text-xs text-on-surface-variant">
                        Belum ada skor leaderboard bulan ini. Jadilah yang pertama meraih peringkat #1!
                    </div>
                </template>
            </div>
        </section>
    @endif
@endsection
