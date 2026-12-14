@extends('layouts.app')

@section('title', 'AI Ketawa × Telkomsel — Hiburan & Jokes AI Harian')

@php
    $dailyList = is_array($dailyJokes ?? null) ? array_values($dailyJokes) : [];
    $favoriteList = is_array($favoriteJokes ?? null) ? array_values($favoriteJokes) : [];
    $quizList = is_array($quizzes ?? null) ? array_values($quizzes) : [];
    $categoryList = is_array($categories ?? null) ? array_values($categories) : [];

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
            src="{{ $heroImageUrl ?? asset('images/hero-ketawa.jpg') }}"
            alt="Latar belakang AI Ketawa"
            class="pointer-events-none absolute inset-0 z-0 h-full w-full object-cover opacity-35 select-none"
        >
        <div class="pointer-events-none absolute inset-0 z-0 bg-gradient-to-br from-[#00236f]/75 via-[#1e3a8a]/65 to-[#00236f]/85"></div>

        <div class="relative z-10 mx-auto max-w-6xl grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-center">
            <div class="lg:col-span-8">
                <h1 class="font-display text-[28px] leading-[36px] font-bold tracking-tight text-on-primary mb-2 md:text-4xl md:leading-[44px]">
                    Lagi Butuh Hiburan? Yuk, Ketawa Bareng AI!
                </h1>
                <p class="text-sm leading-relaxed text-primary-fixed mb-5 md:text-base max-w-2xl">
                    AI Ketawa siap menemani hari-harimu dengan jokes lucu, konten kocak, dan hiburan yang bikin senyum setiap saat.
                </p>

                {{-- Interactive Tanya AI Prompt Bar --}}
                <form @submit.prevent="submitAiJoke()" class="mb-4">
                    <div class="flex items-center gap-2 rounded-full bg-surface-container-lowest p-1.5 pl-4 shadow-md ring-1 ring-white/20">
                        <label for="ai-prompt-input" class="sr-only">Mau jokes tentang apa hari ini?</label>
                        <input
                            id="ai-prompt-input"
                            name="prompt"
                            type="text"
                            x-model="prompt"
                            :maxlength="promptMaxLength"
                            required
                            placeholder="Mau jokes tentang apa hari ini?"
                            class="min-h-10 flex-1 border-0 bg-transparent p-0 text-sm text-on-surface placeholder:text-outline focus:ring-0 focus:outline-none md:text-base"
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
                <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1" role="group" aria-label="Pilih mood atau kategori jokes">
                    @foreach ($categoryList as $cat)
                        @php
                            $slug = strtolower((string) ($cat['slug'] ?? $cat['name']));
                            $style = $chipStyles[$slug] ?? ['bg' => 'bg-primary-fixed text-on-primary-fixed', 'icon' => 'smile'];
                            $catName = $cat['name'];
                        @endphp
                        <button
                            type="button"
                            @click="selectedMood = @js($catName); document.getElementById('ai-prompt-input')?.focus();"
                            :class="selectedMood === @js($catName) ? 'ring-2 ring-secondary-container shadow-md' : 'opacity-95 hover:opacity-100'"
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
            </div>

            {{-- Desktop Session Status Panel --}}
            <div class="hidden lg:block lg:col-span-4">
                <div class="rounded-2xl border border-white/25 bg-white/10 p-5 backdrop-blur-md shadow-md">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-secondary-container">Status Sesi AI</span>
                        <template x-if="token">
                            <span class="rounded-full bg-pastel-mint px-2.5 py-0.5 text-[11px] font-extrabold text-green-900 tabular-nums" x-text="`Aktif • ${token.remaining_uses}/${token.max_uses}`"></span>
                        </template>
                        <template x-if="!token">
                            <span class="rounded-full bg-white/20 px-2.5 py-0.5 text-[11px] font-bold text-white">Belum Aktif</span>
                        </template>
                    </div>
                    <p class="text-xs leading-relaxed text-primary-fixed mb-4">
                        Mood terpilih: <strong class="text-white" x-text="selectedMood"></strong>. Jika AI gagal merespons atau terblokir filter keamanan, kuota Anda tidak terpotong.
                    </p>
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
            <a href="#favorit" class="inline-flex items-center gap-0.5 text-xs font-bold text-primary hover:underline">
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

        {{-- Category Pastel Cards (Mobile horizontal scroll, Desktop 5-col grid) --}}
        <div class="flex gap-3 overflow-x-auto no-scrollbar pb-1 md:grid md:grid-cols-5 md:overflow-visible">
            @foreach ($categoryList as $idx => $cat)
                @php
                    $theme = $pastelCardThemes[$idx % count($pastelCardThemes)];
                @endphp
                <button
                    type="button"
                    @click="selectedMood = @js($cat['name']); document.getElementById('ai-prompt-input')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => document.getElementById('ai-prompt-input')?.focus(), 250);"
                    class="w-40 shrink-0 cursor-pointer rounded-xl p-4 text-left flex flex-col justify-between transition hover:-translate-y-0.5 active:scale-95 md:w-auto {{ $theme['card'] }}"
                >
                    <div class="mb-3 flex h-9 w-9 items-center justify-center rounded-lg bg-surface-container-lowest shadow-2xs">
                        @if (!empty($cat['image_path']))
                            <img src="{{ asset('storage/' . $cat['image_path']) }}" alt="{{ $cat['name'] }}" class="h-6 w-6 rounded object-cover">
                        @else
                            <svg class="h-5 w-5 {{ $theme['icon_color'] }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/>
                            </svg>
                        @endif
                    </div>
                    <div>
                        <h3 class="font-display text-sm font-bold text-on-surface mb-0.5">Jokes {{ $cat['name'] }}</h3>
                        <p class="text-xs text-on-surface-variant">{{ $theme['sub'] }}</p>
                    </div>
                </button>
            @endforeach
        </div>
    </section>

    {{-- 3. Kuis & Tantangan Lucu --}}
    <section class="bg-surface-container-low py-6" id="kuis">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mb-4">
                <div class="flex items-center justify-between mb-1">
                    <h2 class="font-display text-xl font-bold text-on-surface">🏆 Kuis &amp; Tantangan Lucu</h2>
                    @if ($featuredQuiz)
                        <a href="{{ route('quizzes.play', ['slug' => $featuredQuiz['slug']]) }}" class="inline-flex items-center gap-0.5 text-xs font-bold text-primary shrink-0 hover:underline">
                            <span>Lihat semua</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                        </a>
                    @endif
                </div>
                <p class="text-xs text-on-surface-variant sm:text-sm">Uji seberapa receh selera humormu dan temukan tipe jokes kamu!</p>
            </div>

            @if ($featuredQuiz)
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:items-start">
                    {{-- Featured Quiz Card --}}
                    <div class="{{ count($secondaryQuizzes) > 0 ? 'lg:col-span-7' : 'lg:col-span-12' }} rounded-2xl border border-outline-variant/40 bg-white p-4 shadow-xs sm:p-5">
                        <div class="flex items-center justify-between mb-3">
                            <span class="rounded-full px-3 py-1 text-[11px] font-bold {{ $featuredQuiz['is_public'] ? 'bg-secondary-fixed text-on-secondary-fixed' : 'bg-tertiary-fixed text-on-tertiary-fixed-variant' }}">
                                {{ $featuredQuiz['quiz_type_label'] }} • {{ $featuredQuiz['is_public'] ? 'Gratis' : 'Khusus Token Aktif' }}
                            </span>
                            <svg class="h-5 w-5 text-primary-container" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3m.08 4h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/>
                            </svg>
                        </div>

                        <h3 class="font-display text-lg font-bold text-on-surface mb-1.5">{{ $featuredQuiz['title'] }}</h3>
                        <p class="text-xs text-on-surface-variant mb-4 sm:text-sm">
                            {{ !empty($featuredQuiz['description']) ? $featuredQuiz['description'] : "Berisi {$featuredQuiz['questions_count']} pertanyaan seru untuk menguji selera humormu!" }}
                        </p>

                        <a
                            href="{{ route('quizzes.play', ['slug' => $featuredQuiz['slug']]) }}"
                            class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary-container px-4 py-3 text-sm font-bold text-on-primary transition hover:bg-primary active:scale-95"
                        >
                            <span>Mulai Kuis Sekarang</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                            </svg>
                        </a>
                    </div>

                    {{-- Secondary Quiz Cards --}}
                    @if (count($secondaryQuizzes) > 0)
                        <div class="lg:col-span-5 grid grid-cols-2 gap-3 lg:grid-cols-1">
                            @foreach ($secondaryQuizzes as $qIdx => $quiz)
                                @php
                                    $iconBg = $qIdx % 2 === 0 ? 'bg-pastel-peach text-tertiary-container' : 'bg-pastel-sky text-primary';
                                @endphp
                                <a
                                    href="{{ route('quizzes.play', ['slug' => $quiz['slug']]) }}"
                                    class="flex flex-col justify-between rounded-2xl border border-outline-variant/40 bg-surface-container-lowest p-3.5 shadow-xs transition hover:-translate-y-0.5 active:scale-95 lg:flex-row lg:items-center lg:gap-4"
                                >
                                    <div class="flex items-center justify-between mb-2.5 lg:mb-0 lg:shrink-0">
                                        <div class="flex h-9 w-9 items-center justify-center rounded-xl {{ $iconBg }}">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3m.08 4h.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Z"/>
                                            </svg>
                                        </div>
                                        <svg class="h-5 w-5 text-on-surface-variant lg:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <circle cx="12" cy="12" r="9"/><path fill="currentColor" d="m10 8 6 4-6 4V8z"/>
                                        </svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <h4 class="font-display text-sm font-bold text-on-surface mb-0.5">{{ $quiz['title'] }}</h4>
                                        <p class="text-[11px] text-on-surface-variant">{{ $quiz['quiz_type_label'] }} • {{ $quiz['questions_count'] }} Soal</p>
                                    </div>
                                    <svg class="hidden h-5 w-5 shrink-0 text-primary lg:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9"/><path fill="currentColor" d="m10 8 6 4-6 4V8z"/>
                                    </svg>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-outline-variant bg-white/80 p-5 text-sm text-on-surface-variant">
                    Kuis interaktif belum tersedia. Admin dapat menerbitkan kuis dari CMS Filament.
                </div>
            @endif
        </div>
    </section>

    {{-- 4. Konten Favorit Pengguna --}}
    <section class="mx-auto max-w-6xl px-4 py-6 sm:px-6" id="favorit">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-display text-xl font-bold text-on-surface">❤️ Konten Favorit Pengguna</h2>
            <a href="#jokes-hari-ini" class="inline-flex items-center gap-0.5 text-xs font-bold text-primary hover:underline">
                <span>Lihat semua</span>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-5 md:gap-4">
            @foreach ($categoryList as $idx => $cat)
                @php
                    $theme = $pastelCardThemes[$idx % count($pastelCardThemes)];
                    $isLastWideOnMobile = $idx === 4 && count($categoryList) === 5;
                @endphp
                @if ($isLastWideOnMobile)
                    <button
                        type="button"
                        @click="selectedMood = @js($cat['name']); document.getElementById('ai-prompt-input')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => document.getElementById('ai-prompt-input')?.focus(), 250);"
                        class="col-span-2 md:col-span-1 cursor-pointer rounded-xl bg-surface-container p-3.5 text-left flex items-center justify-between md:flex-col md:items-start transition hover:-translate-y-0.5 active:scale-95"
                    >
                        <div class="flex items-center gap-3 md:block">
                            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-surface-container-lowest md:mb-2">
                                <svg class="h-5 w-5 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5Z"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-display text-sm font-bold text-on-surface">Jokes {{ $cat['name'] }}</h3>
                                <p class="text-[11px] text-on-surface-variant">{{ $theme['sub'] }}</p>
                            </div>
                        </div>
                        <svg class="h-5 w-5 text-on-surface-variant md:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                    </button>
                @else
                    <button
                        type="button"
                        @click="selectedMood = @js($cat['name']); document.getElementById('ai-prompt-input')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => document.getElementById('ai-prompt-input')?.focus(), 250);"
                        class="cursor-pointer rounded-xl p-3.5 text-left transition hover:-translate-y-0.5 active:scale-95 {{ $theme['card'] }}"
                    >
                        <svg class="mb-2 block h-5 w-5 {{ $theme['icon_color'] }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/>
                        </svg>
                        <h3 class="font-display text-sm font-bold text-on-surface">Jokes {{ $cat['name'] }}</h3>
                        <p class="mt-1 text-[11px] text-on-surface-variant">{{ $theme['sub'] }}</p>
                    </button>
                @endif
            @endforeach
        </div>

        @if (!empty($favoriteList))
            <div class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-3">
                @foreach (array_slice($favoriteList, 0, 3) as $fav)
                    <a
                        href="{{ route('jokes.show', ['slug' => $fav['slug']]) }}"
                        class="flex flex-col justify-between rounded-xl border border-outline-variant/40 bg-surface-container-lowest p-4 shadow-2xs transition hover:border-primary/40"
                    >
                        <div>
                            <span class="inline-block rounded-full bg-surface-container px-2.5 py-0.5 text-[11px] font-bold text-primary">
                                {{ $fav['category'] ?? 'Umum' }}
                            </span>
                            <p class="mt-2 line-clamp-3 text-sm font-medium leading-relaxed text-on-surface">{{ $fav['content'] }}</p>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-[11px] font-semibold text-on-surface-variant">
                            <span>{{ $fav['likes_count'] }} suka</span>
                            <span class="text-primary font-bold">Baca &rarr;</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endsection
