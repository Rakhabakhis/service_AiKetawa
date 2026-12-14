@extends('layouts.app')

@section('title', 'AI Ketawa — Tanya AI & Jokes Harian')

@section('content')
<div class="mx-auto max-w-5xl px-4 pt-8 sm:px-6 sm:pt-12">
    {{-- Hero + Kotak Tanya AI --}}
    <section class="grid gap-8 lg:grid-cols-12 lg:items-start">
        <div class="lg:col-span-5 lg:pt-2">
            <p class="inline-block rounded-md border-2 border-zinc-900 bg-amber-300 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-zinc-950">
                One-Shot Comedy AI
            </p>
            <h1 class="mt-4 text-4xl font-black tracking-tight text-zinc-950 sm:text-5xl">
                Butuh ketawa cepat tanpa basa-basi?
            </h1>
            <p class="mt-4 text-base leading-relaxed text-zinc-700">
                Ketik topik yang lagi kamu pikirkan, pilih suasana hatinya, dan AI Ketawa langsung kasih satu setup + punchline yang segar.
            </p>

            <div class="mt-6 rounded-xl border-2 border-zinc-900 bg-white p-4">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-bold text-zinc-900">Status Sesi Kamu</span>
                    <template x-if="token">
                        <span class="font-extrabold text-amber-700" x-text="`Sisa kuota: ${token.remaining_uses}/${token.max_uses}`"></span>
                    </template>
                    <template x-if="!token">
                        <span class="font-semibold text-zinc-600">Belum ada token aktif</span>
                    </template>
                </div>
                <p class="mt-1.5 text-xs text-zinc-600">
                    Jika AI gagal merespons atau topik terblokir filter keamanan, kuota Anda tidak akan terpotong.
                </p>
            </div>
        </div>

        <div class="lg:col-span-7">
            <div class="rounded-2xl border-2 border-zinc-900 bg-white p-5 shadow-[6px_6px_0_0_#18181B] sm:p-6">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-extrabold text-zinc-950">Kotak Tanya AI</h2>
                    <span class="text-xs font-bold text-zinc-500" x-text="`${prompt.length}/${promptMaxLength} karakter`"></span>
                </div>

                <form @submit.prevent="submitAiJoke()" class="mt-4 space-y-4">
                    <div>
                        <span class="block text-xs font-bold uppercase tracking-wider text-zinc-600">Pilih Mood Jokes</span>
                        <div class="mt-2 flex flex-wrap gap-2" role="group" aria-label="Pilih mood jokes">
                            <template x-for="mood in moods" :key="mood">
                                <button
                                    type="button"
                                    @click="selectedMood = mood"
                                    :aria-pressed="selectedMood === mood"
                                    :class="selectedMood === mood
                                        ? 'border-zinc-900 bg-amber-400 text-zinc-950'
                                        : 'border-zinc-300 bg-[#FAF7F0] text-zinc-700 hover:border-zinc-900'"
                                    class="min-h-10 rounded-lg border-2 px-3.5 text-sm font-bold transition"
                                    x-text="mood"
                                ></button>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label for="ai-prompt-input" class="block text-sm font-bold text-zinc-900">Topik atau ide jokes</label>
                        <textarea
                            id="ai-prompt-input"
                            name="prompt"
                            rows="3"
                            x-model="prompt"
                            :maxlength="promptMaxLength"
                            required
                            placeholder="Contoh: jokes tentang meeting hari Senin yang kelamaan..."
                            class="mt-1.5 w-full rounded-xl border-2 border-zinc-900 bg-[#FAF7F0] p-3.5 text-base text-zinc-950 placeholder:text-zinc-400"
                        ></textarea>
                    </div>

                    <div role="status" aria-live="polite">
                        <p x-show="aiError" x-text="aiError" class="rounded-xl border border-rose-600 bg-rose-50 px-3.5 py-2.5 text-sm font-semibold text-rose-700"></p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            :disabled="generating"
                            class="inline-flex min-h-12 flex-1 items-center justify-center rounded-xl border-2 border-zinc-900 bg-amber-400 px-5 text-base font-extrabold text-zinc-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <span x-show="!generating" x-text="token ? 'Buat Jokes Sekarang' : 'Masukkan Token & Buat Jokes'"></span>
                            <span x-show="generating">Sedang meracik punchline...</span>
                        </button>
                    </div>
                </form>

                {{-- Hasil Jokes AI --}}
                <div x-show="jokeResult" x-cloak class="mt-6 rounded-xl border-2 border-zinc-900 bg-amber-50 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-amber-800">Hasil Tanya AI</span>
                        <span class="text-xs font-bold text-zinc-700" x-show="token" x-text="`Sisa kuota: ${token?.remaining_uses}/${token?.max_uses}`"></span>
                    </div>
                    <p class="mt-2 whitespace-pre-line text-base font-semibold leading-relaxed text-zinc-950" x-text="jokeResult"></p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a
                            :href="whatsappShareUrl(jokeResult)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-10 items-center rounded-lg border-2 border-zinc-900 bg-white px-3.5 text-xs font-extrabold text-zinc-950 hover:bg-zinc-100"
                        >
                            Bagikan ke WhatsApp
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Kategori Jokes --}}
    <section class="mt-14">
        <div class="flex items-baseline justify-between gap-4">
            <h2 class="text-2xl font-black text-zinc-950">Kategori Favorit</h2>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-5">
            @foreach ($categories as $category)
                <div class="rounded-xl border-2 border-zinc-900 bg-white p-4">
                    @if ($category->image_path)
                        <img
                            src="{{ asset('storage/' . $category->image_path) }}"
                            alt="{{ $category->name }}"
                            class="mb-3 h-10 w-10 rounded-lg border border-zinc-900 object-cover"
                        >
                    @endif
                    <p class="text-base font-extrabold text-zinc-950">{{ $category->name }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Jokes Hari Ini --}}
    <section class="mt-14">
        <h2 class="text-2xl font-black text-zinc-950">Jokes Hari Ini</h2>
        @if ($dailyJokes->isEmpty())
            <div class="mt-4 rounded-xl border-2 border-dashed border-zinc-400 bg-white/60 p-6 text-sm text-zinc-600">
                Belum ada jokes hari ini yang ditayangkan. Admin dapat menambahkannya dari CMS Filament.
            </div>
        @else
            <div class="mt-5 grid gap-4 md:grid-cols-3">
                @foreach ($dailyJokes as $joke)
                    <article class="flex flex-col justify-between rounded-xl border-2 border-zinc-900 bg-white p-5">
                        <div>
                            <span class="inline-block rounded bg-amber-200 px-2 py-0.5 text-xs font-bold text-zinc-900">
                                {{ $joke->category?->name ?? 'Umum' }}
                            </span>
                            <p class="mt-3 whitespace-pre-line text-sm font-semibold leading-relaxed text-zinc-900">{{ $joke->content }}</p>
                        </div>
                        <div class="mt-4 flex items-center justify-between border-t border-zinc-200 pt-3 text-xs font-bold text-zinc-600">
                            <span>{{ $joke->likes_count }} suka</span>
                            <a
                                href="https://wa.me/?text={{ urlencode($joke->content . "\n\nBaca jokes lainnya di AI Ketawa: " . route('home')) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-zinc-950 underline underline-offset-4"
                            >
                                Bagikan
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Konten Favorit --}}
    @if ($favoriteJokes->isNotEmpty())
        <section class="mt-14">
            <h2 class="text-2xl font-black text-zinc-950">Jokes Paling Disukai</h2>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                @foreach ($favoriteJokes as $joke)
                    <article class="rounded-xl border-2 border-zinc-900 bg-white p-5">
                        <span class="inline-block rounded bg-zinc-100 px-2 py-0.5 text-xs font-bold text-zinc-800">
                            {{ $joke->category?->name ?? 'Umum' }}
                        </span>
                        <p class="mt-2.5 whitespace-pre-line text-sm font-medium leading-relaxed text-zinc-900">{{ $joke->content }}</p>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
