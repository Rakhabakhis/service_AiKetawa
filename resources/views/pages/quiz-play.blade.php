@extends('layouts.app')

@section('title', $shareMeta['title'])
@section('description', $shareMeta['description'])
@section('og_title', $shareMeta['title'])
@section('og_description', $shareMeta['description'])
@section('og_url', $shareMeta['url'])

@section('content')
<div class="mx-auto max-w-2xl px-4 pt-8 pb-6 sm:px-6">
    @if ($isLocked)
        <div class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 ambient-shadow">
            <span class="inline-block rounded-full bg-tertiary-fixed px-3 py-1 text-xs font-bold text-on-tertiary-fixed-variant">
                Kuis Eksklusif Pemilik Token
            </span>
            <h1 class="mt-4 font-display text-2xl font-extrabold text-primary">{{ $quiz['title'] }}</h1>
            @if (!empty($quiz['description']))
                <p class="mt-2 text-sm text-on-surface-variant">{{ $quiz['description'] }}</p>
            @endif
            <p class="mt-3 text-sm font-medium text-on-surface-variant">
                Aktifkan paket atau masukkan kode token aktif untuk memainkan kuis ini &amp; meraih poin Leaderboard. Bermain kuis <strong>tidak memotong kuota generate AI</strong> Anda.
            </p>
            <div class="mt-5 flex flex-wrap gap-3">
                <button
                    type="button"
                    @click="openPremiumModal('quiz_locked')"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-[#E1062C] px-5 text-sm font-extrabold text-white hover:bg-[#b80523]"
                >
                    Aktifkan Paket Premium
                </button>
                <button
                    type="button"
                    @click="openTokenModal()"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-primary px-5 text-sm font-bold text-on-primary hover:bg-primary-container"
                >
                    Masukkan Kode Token
                </button>
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-xl border border-outline-variant bg-white px-5 text-sm font-bold text-primary hover:bg-surface-container-low">
                    Kembali ke Beranda
                </a>
            </div>
        </div>
    @else
        <div
            x-data="quizPlayer(@js($quizData))"
            class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 ambient-shadow sm:p-8"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="inline-block rounded-full bg-secondary-fixed px-3 py-1 text-xs font-bold text-on-secondary-fixed">
                    {{ $quiz['quiz_type_label'] }}
                </span>
                <template x-if="!finished && quiz.questions.length > 0">
                    <span class="text-xs font-bold text-on-surface-variant tabular-nums" x-text="`Soal ${currentIndex + 1} dari ${quiz.questions.length}`"></span>
                </template>
            </div>

            <h1 class="mt-3 font-display text-2xl font-extrabold text-primary sm:text-3xl">{{ $quiz['title'] }}</h1>
            @if (!empty($quiz['description']))
                <p class="mt-1.5 text-sm text-on-surface-variant">{{ $quiz['description'] }}</p>
            @endif

            @if (!empty($shareMeta['matched_result']))
                <div class="mt-4 rounded-xl border border-outline-variant/50 bg-surface-container-low p-3 text-xs text-on-surface-variant">
                    Hasil yang dibagikan temanmu: <strong class="text-primary">{{ $shareMeta['matched_result']['title'] }}</strong>. Yuk mainkan untuk tahu hasilmu sendiri!
                </div>
            @endif

            <template x-if="quiz.questions.length === 0">
                <p class="mt-6 rounded-xl border border-dashed border-outline-variant p-5 text-sm text-on-surface-variant">
                    Kuis ini belum memiliki pertanyaan.
                </p>
            </template>

            {{-- Soal Aktif --}}
            <template x-if="!finished && currentQuestion">
                <div class="mt-6">
                    <div class="h-2.5 w-full overflow-hidden rounded-full bg-surface-container-high">
                        <div class="h-full rounded-full bg-primary-container transition-all duration-300" :style="`width: ${progressPercent}%`"></div>
                    </div>

                    <h2 class="mt-5 font-display text-lg font-bold text-on-surface" x-text="currentQuestion.question_text"></h2>

                    <div class="mt-4 space-y-2.5">
                        <template x-for="(option, idx) in currentQuestion.options_json" :key="idx">
                            <button
                                type="button"
                                @click="selectOption(option)"
                                class="flex min-h-12 w-full cursor-pointer items-center justify-between rounded-xl border border-outline-variant/50 bg-surface-container-low px-4 py-3 text-left text-sm font-semibold text-on-surface transition hover:border-primary hover:bg-primary-fixed/40 active:scale-[0.99]"
                            >
                                <span x-text="option.label"></span>
                                <span class="text-xs font-bold text-primary">&rarr;</span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            {{-- Hasil Akhir --}}
            <template x-if="finished && finalResult">
                <div class="mt-6 rounded-2xl border border-outline-variant/50 bg-surface-container-low p-6">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-primary">Hasil Kuis Kamu</span>
                        <template x-if="scoreText">
                            <span class="rounded-full bg-secondary-fixed px-3 py-0.5 text-xs font-extrabold text-on-secondary-fixed" x-text="`Skor: ${scoreText}`"></span>
                        </template>
                    </div>

                    <h2 class="mt-3 font-display text-2xl font-extrabold text-primary" x-text="finalResult.title"></h2>
                    <p class="mt-2 text-sm leading-relaxed text-on-surface-variant" x-show="finalResult.description" x-text="finalResult.description"></p>
                    <p class="mt-3 rounded-xl border border-outline-variant/50 bg-white p-3.5 text-sm font-bold text-on-surface" x-show="finalResult.punchline" x-text="finalResult.punchline"></p>
                    <p
                        x-show="pointsNotice"
                        x-cloak
                        x-text="pointsNotice"
                        class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-pastel-mint px-3 py-1 text-xs font-extrabold text-green-900"
                    ></p>

                    <div class="mt-5 flex flex-col gap-2.5 sm:flex-row">
                        <a
                            :href="whatsappShareUrl()"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-secondary-container px-4 text-sm font-extrabold text-on-secondary-fixed hover:brightness-95"
                        >
                            Bagikan Hasil ke WhatsApp
                        </a>
                        <a
                            href="{{ route('home') }}#tanya-ai-hero"
                            class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-primary px-4 text-sm font-bold text-on-primary hover:bg-primary-container"
                        >
                            Lanjut ke Tanya AI
                        </a>
                        <button
                            type="button"
                            @click="restart()"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl border border-outline-variant bg-white px-4 text-sm font-bold text-on-surface hover:bg-surface-container"
                        >
                            Main Lagi
                        </button>
                    </div>
                </div>
            </template>
        </div>
    @endif
</div>
@endsection
