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
            <span class="inline-block rounded-full bg-secondary-fixed px-3 py-1 text-xs font-bold text-on-secondary-fixed">
                {{ !empty($publicLimitReached) ? 'Batas Baca Gratis Publik Tercapai' : 'Konten Eksklusif Pemilik Token' }}
            </span>
            <h1 class="mt-4 font-display text-2xl font-extrabold text-primary">
                {{ !empty($publicLimitReached) ? 'Kuota Baca Gratis Kamu Sudah Habis' : 'Jokes Khusus Pemilik Token Aktif' }}
            </h1>
            <p class="mt-2 text-sm text-on-surface-variant">
                @if (!empty($publicLimitReached))
                    Pengunjung publik dibatasi maksimal {{ (int) ($publicJokeQuota['limit'] ?? 2) }}× baca jokes gratis per hari. Aktifkan paket langganan atau masukkan kode token aktif untuk akses tanpa batas!
                @else
                    Masukkan kode token aktif untuk membaca jokes ini. Tenang, membuka konten ini <strong>tidak memotong kuota AI</strong> Anda.
                @endif
            </p>
            <div class="mt-5 flex flex-wrap gap-3">
                <button
                    type="button"
                    @click="openPremiumModal({{ !empty($publicLimitReached) ? "'joke_limit'" : "'token_only'" }})"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-[#E1062C] px-5 text-sm font-extrabold text-white transition hover:bg-[#b80523]"
                >
                    Lihat Paket Premium
                </button>
                <button
                    type="button"
                    @click="openTokenModal()"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-primary px-5 text-sm font-bold text-on-primary transition hover:bg-primary-container"
                >
                    Masukkan Kode Token
                </button>
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-xl border border-outline-variant bg-white px-5 text-sm font-bold text-primary hover:bg-surface-container-low">
                    Kembali ke Beranda
                </a>
            </div>
        </div>
    @else
        <article class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 ambient-shadow sm:p-8">
            <div class="flex items-center justify-between gap-2">
                <span class="inline-block rounded-full bg-secondary-fixed px-3 py-1 text-xs font-bold text-on-secondary-fixed">
                    {{ $joke->category?->name ?? 'Umum' }}
                </span>
                @if ($joke->is_daily_featured)
                    <span class="text-xs font-bold text-primary">🔥 Jokes Hari Ini</span>
                @endif
            </div>

            <h1 class="mt-5 whitespace-pre-line font-display text-xl font-bold leading-relaxed text-on-surface sm:text-2xl">{{ $joke->content }}</h1>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-outline-variant/40 pt-5">
                <button
                    type="button"
                    x-data="jokeLikeButton({{ $joke->id }}, {{ $displayLikes }})"
                    @click="toggleLike()"
                    :aria-pressed="liked"
                    class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 text-sm font-bold transition"
                    :class="liked ? 'border-secondary-container bg-secondary-fixed text-on-secondary-fixed' : 'border-outline-variant bg-surface-container-low text-on-surface hover:bg-surface-container'"
                >
                    <span x-text="liked ? 'Disukai' : 'Suka'"></span>
                    <span class="rounded-full bg-primary px-2 py-0.5 text-xs text-on-primary tabular-nums" x-text="count"></span>
                </button>

                <div class="flex flex-wrap gap-2.5">
                    <a
                        href="{{ $shareMeta['whatsapp_url'] }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-h-11 items-center rounded-xl bg-primary-fixed px-4 text-sm font-bold text-primary hover:brightness-95"
                    >
                        Bagikan ke WhatsApp
                    </a>
                    <a
                        href="{{ route('home') }}#tanya-ai-hero"
                        class="inline-flex min-h-11 items-center rounded-xl bg-primary px-4 text-sm font-bold text-on-primary hover:bg-primary-container"
                    >
                        Coba Tanya AI
                    </a>
                </div>
            </div>
        </article>
    @endif
</div>
@endsection
