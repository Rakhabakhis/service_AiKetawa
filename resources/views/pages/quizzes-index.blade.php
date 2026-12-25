@extends('layouts.app')

@section('title', 'Daftar Paket Challenge Kuis — AI Ketawa × Telkomsel')
@section('description', 'Kumpulan paket Challenge kuis pengetahuan umum dan tebak-tebakan seru. 1 soal benar = 1 poin Leaderboard!')

@section('content')
<section
    class="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6"
    x-data="{ filterTab: 'all', themeTab: 'all' }"
>
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('home') }}#kuis" class="mb-2 inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/>
                </svg>
                <span>Kembali ke Beranda</span>
            </a>
            <h1 class="font-display text-2xl font-extrabold tracking-tight text-on-surface sm:text-3xl">
                🏆 Paket Challenge Kuis
            </h1>
            <p class="mt-1 text-xs text-on-surface-variant sm:text-sm">
                Kerjakan berbagai paket kuis seru. Setiap jawaban benar bernilai poin langsung ke Leaderboard (1× klaim poin per paket).
            </p>
        </div>

        @if ($activeToken && $totalQuizzes > 0)
            <div class="rounded-2xl border border-secondary-container/70 bg-secondary-fixed/40 px-4 py-2.5 text-xs">
                <span class="block font-semibold text-on-secondary-fixed">Progres Challenge Kamu</span>
                <span class="font-display text-base font-extrabold text-primary tabular-nums">{{ $completedCount }} / {{ $totalQuizzes }} Paket Selesai</span>
                @if (($remainingPoints ?? 0) > 0)
                    <span class="block text-[11px] font-bold text-green-800 tabular-nums">Potensi sisa poin: +{{ $remainingPoints }} pt</span>
                @endif
            </div>
        @endif
    </div>

    @if (! $activeToken && $totalQuizzes > 0)
        <div class="mb-5 flex flex-col gap-3 rounded-2xl border border-primary/20 bg-primary-fixed/40 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-extrabold text-primary sm:text-sm">Aktifkan Paket / Token untuk Membuka Semua Challenge Kuis</p>
                <p class="mt-0.5 text-xs text-on-surface-variant">Mainkan seluruh paket kuis berpoin tanpa memotong kuota AI dan kejar posisi teratas Leaderboard.</p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <button type="button" @click="openPremiumModal('quiz_locked')" class="inline-flex min-h-9 cursor-pointer items-center rounded-xl bg-[#E1062C] px-3.5 text-xs font-extrabold text-white">Aktifkan Paket</button>
                <button type="button" @click="openTokenModal()" class="inline-flex min-h-9 cursor-pointer items-center rounded-xl bg-primary px-3.5 text-xs font-bold text-white">Masukkan Token</button>
            </div>
        </div>
    @endif

    {{-- Filter Tabs --}}
    @if ($totalQuizzes > 0)
        <div class="mb-5 flex flex-col gap-2.5">
            @if ($activeToken)
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="filterTab = 'all'"
                        :class="filterTab === 'all' ? 'bg-primary text-white shadow-xs' : 'border border-outline-variant/60 bg-white text-on-surface-variant hover:text-primary'"
                        class="cursor-pointer rounded-full px-3.5 py-1.5 text-xs font-bold transition"
                    >
                        Semua ({{ $totalQuizzes }})
                    </button>
                    <button
                        type="button"
                        @click="filterTab = 'todo'"
                        :class="filterTab === 'todo' ? 'bg-primary text-white shadow-xs' : 'border border-outline-variant/60 bg-white text-on-surface-variant hover:text-primary'"
                        class="cursor-pointer rounded-full px-3.5 py-1.5 text-xs font-bold transition"
                    >
                        Belum Dikerjakan ({{ max(0, $totalQuizzes - $completedCount) }})
                    </button>
                    <button
                        type="button"
                        @click="filterTab = 'done'"
                        :class="filterTab === 'done' ? 'bg-primary text-white shadow-xs' : 'border border-outline-variant/60 bg-white text-on-surface-variant hover:text-primary'"
                        class="cursor-pointer rounded-full px-3.5 py-1.5 text-xs font-bold transition"
                    >
                        Selesai ({{ $completedCount }})
                    </button>
                </div>
            @endif

            @if (count($themes ?? []) > 1)
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1">
                    <button
                        type="button"
                        @click="themeTab = 'all'"
                        :class="themeTab === 'all' ? 'bg-secondary-fixed text-on-secondary-fixed border-secondary-container' : 'bg-white text-on-surface-variant border-outline-variant/50 hover:text-primary'"
                        class="shrink-0 cursor-pointer rounded-full border px-3 py-1 text-[11px] font-bold transition"
                    >
                        Semua Topik
                    </button>
                    @foreach ($themes as $themeName)
                        <button
                            type="button"
                            @click="themeTab = @js($themeName)"
                            :class="themeTab === @js($themeName) ? 'bg-secondary-fixed text-on-secondary-fixed border-secondary-container' : 'bg-white text-on-surface-variant border-outline-variant/50 hover:text-primary'"
                            class="shrink-0 cursor-pointer rounded-full border px-3 py-1 text-[11px] font-bold transition"
                        >
                            {{ $themeName }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    @if ($totalQuizzes > 0)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($quizzes as $quiz)
                @php
                    $done = $quiz['attempt'] !== null;
                    $isLocked = (bool) ($quiz['is_locked'] ?? false);
                    $themeLabel = trim((string) ($quiz['theme'] ?: $quiz['quiz_type_label']));
                @endphp
                <article
                    x-show="(filterTab === 'all' || (filterTab === 'done' && {{ $done ? 'true' : 'false' }}) || (filterTab === 'todo' && {{ $done ? 'false' : 'true' }})) && (themeTab === 'all' || themeTab === @js($themeLabel))"
                    class="flex flex-col justify-between rounded-2xl border border-outline-variant/45 bg-surface-container-lowest p-5 shadow-xs transition hover:-translate-y-0.5"
                >
                    <div>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="rounded-full bg-primary-fixed px-2.5 py-1 text-[11px] font-bold text-primary">
                                {{ $quiz['theme'] ?: $quiz['quiz_type_label'] }}
                            </span>
                            @if ($done)
                                <span class="rounded-full bg-pastel-mint px-2.5 py-1 text-[11px] font-extrabold text-green-900 tabular-nums">
                                    ✅ Selesai • {{ $quiz['attempt']['correct_count'] }}/{{ $quiz['attempt']['total_questions'] }}
                                </span>
                            @elseif (!empty($quiz['is_auto_generated']))
                                <span class="rounded-full bg-secondary-fixed px-2.5 py-1 text-[10px] font-bold text-on-secondary-fixed">
                                    ✨ Challenge Harian
                                </span>
                            @endif
                        </div>

                        <h2 class="font-display text-lg font-bold text-on-surface">{{ $quiz['title'] }}</h2>
                        <p class="mt-1.5 text-xs leading-relaxed text-on-surface-variant">
                            {{ !empty($quiz['description']) ? $quiz['description'] : "Jawab {$quiz['questions_count']} soal untuk mengumpulkan poin Leaderboard." }}
                        </p>
                    </div>

                    <div class="mt-4 border-t border-outline-variant/30 pt-3.5">
                        <div class="mb-3 flex items-center justify-between text-xs">
                            <span class="font-semibold text-on-surface-variant tabular-nums">{{ $quiz['questions_count'] }} Soal</span>
                            <span class="font-bold text-primary tabular-nums">
                                @if ($done)
                                    +{{ $quiz['attempt']['points_awarded'] }} Poin diraih
                                @else
                                    Maks +{{ $quiz['max_points'] }} Poin ({{ $quiz['points_per_correct'] }} pt/soal)
                                @endif
                            </span>
                        </div>

                        @if ($isLocked)
                            <button
                                type="button"
                                @click="openPremiumModal('quiz_locked')"
                                class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center rounded-xl bg-primary-container px-4 text-xs font-extrabold text-white transition hover:bg-primary"
                            >
                                🔒 Buka Dengan Token
                            </button>
                        @else
                            <a
                                href="{{ route('quizzes.play', ['slug' => $quiz['slug']]) }}"
                                class="inline-flex min-h-10 w-full items-center justify-center rounded-xl px-4 text-xs font-extrabold transition {{ $done ? 'border border-outline-variant bg-white text-primary hover:bg-surface-container-low' : 'bg-primary text-white hover:bg-primary-container' }}"
                            >
                                {{ $done ? 'Latihan Ulang (Tanpa Poin)' : 'Mulai Challenge →' }}
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <div class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-6 text-center text-sm text-on-surface-variant">
            Belum ada paket Challenge kuis yang tayang. Admin dapat membuat atau men-generate paket harian dari CMS Filament.
        </div>
    @endif
</section>
@endsection
