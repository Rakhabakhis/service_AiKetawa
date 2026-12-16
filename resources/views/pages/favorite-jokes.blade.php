@extends('layouts.app')

@section('title', 'Konten Favorit Pengguna — AI Ketawa × Telkomsel')
@section('description', 'Kumpulan jokes paling banyak disukai oleh pengguna AI Ketawa di semua kategori.')

@section('content')
<section class="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('home') }}#favorit" class="inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline mb-2">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/>
                </svg>
                <span>Kembali ke Beranda</span>
            </a>
            <h1 class="font-display text-2xl font-extrabold tracking-tight text-on-surface sm:text-3xl">
                ❤️ Konten Favorit Pengguna
            </h1>
            <p class="mt-1 text-xs text-on-surface-variant sm:text-sm">
                Urutan jokes paling banyak disukai dari seluruh kategori, atau pilih kategori di bawah untuk membuka halamannya masing-masing.
            </p>
        </div>

        <a
            href="{{ route('home') }}#tanya-ai-hero"
            class="inline-flex min-h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95"
        >
            <svg class="h-4 w-4 text-secondary-container" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2l2.1 5.9L20 10l-5.9 2.1L12 18l-2.1-5.9L4 10l5.9-2.1L12 2z"/>
            </svg>
            <span>Tanya AI Sekarang</span>
        </a>
    </div>

    {{-- Category Quick Links (Mengarah ke halaman per kategori) --}}
    <div class="mb-6 flex items-center gap-2 overflow-x-auto no-scrollbar pb-1" role="navigation" aria-label="Buka halaman kategori">
        <span class="shrink-0 rounded-full bg-primary px-3.5 py-1.5 text-xs font-bold text-on-primary shadow-xs">
            Semua Favorit
        </span>
        @foreach ($categories as $catOption)
            <a
                href="{{ route('jokes.category', ['slug' => $catOption['slug'], 'sort' => 'popular']) }}"
                class="shrink-0 inline-flex min-h-9 items-center rounded-full border border-outline-variant/60 bg-surface-container-lowest px-3.5 py-1.5 text-xs font-bold text-on-surface-variant transition hover:border-primary/40 hover:text-primary"
            >
                Jokes {{ $catOption['name'] }}
            </a>
        @endforeach
    </div>

    @if ($jokes->count() > 0)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($jokes as $joke)
                @include('pages.partials.joke-card', [
                    'joke' => $joke,
                    'activeToken' => $activeToken,
                    'publicJokeQuota' => $publicJokeQuota ?? null,
                    'bufferedLikes' => $bufferedLikes,
                ])
            @endforeach
        </div>

        @if ($jokes->hasPages())
            <div class="mt-6 flex items-center justify-between gap-3">
                @if ($jokes->onFirstPage())
                    <span class="inline-flex min-h-10 items-center rounded-xl border border-outline-variant/40 bg-surface-container-low px-4 text-xs font-semibold text-outline">
                        &larr; Sebelumnya
                    </span>
                @else
                    <a href="{{ $jokes->previousPageUrl() }}" class="inline-flex min-h-10 items-center rounded-xl border border-outline-variant bg-white px-4 text-xs font-bold text-primary hover:bg-surface-container-low">
                        &larr; Sebelumnya
                    </a>
                @endif

                <span class="text-xs font-semibold text-on-surface-variant">Halaman {{ $jokes->currentPage() }}</span>

                @if ($jokes->hasMorePages())
                    <a href="{{ $jokes->nextPageUrl() }}" class="inline-flex min-h-10 items-center rounded-xl border border-outline-variant bg-white px-4 text-xs font-bold text-primary hover:bg-surface-container-low">
                        Berikutnya &rarr;
                    </a>
                @else
                    <span class="inline-flex min-h-10 items-center rounded-xl border border-outline-variant/40 bg-surface-container-low px-4 text-xs font-semibold text-outline">
                        Berikutnya &rarr;
                    </span>
                @endif
            </div>
        @endif
    @else
        <div class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-6 text-center text-sm text-on-surface-variant">
            Belum ada konten favorit yang tayang saat ini.
        </div>
    @endif
</section>
@endsection
