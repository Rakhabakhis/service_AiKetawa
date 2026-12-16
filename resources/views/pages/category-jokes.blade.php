@extends('layouts.app')

@section('title', "Jokes {$category->name} — AI Ketawa × Telkomsel")
@section('description', "Kumpulan jokes kategori {$category->name} terbaru dan terlucu di AI Ketawa.")

@section('content')
<section class="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('home') }}#jokes-hari-ini" class="inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline mb-2">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/>
                </svg>
                <span>Kembali ke Beranda</span>
            </a>
            <h1 class="font-display text-2xl font-extrabold tracking-tight text-on-surface sm:text-3xl">
                Jokes {{ $category->name }}
            </h1>
            <p class="mt-1 text-xs text-on-surface-variant sm:text-sm">
                Kumpulan jokes pilihan dan update harian untuk kategori {{ $category->name }}.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            {{-- Sort Switcher: Terbaru / Terpopuler --}}
            <div class="inline-flex items-center rounded-xl border border-outline-variant/60 bg-surface-container-lowest p-1 text-xs font-bold shadow-2xs" role="group" aria-label="Urutkan jokes">
                <a
                    href="{{ route('jokes.category', ['slug' => $category->slug]) }}"
                    @class([
                        'rounded-lg px-3 py-1.5 transition-colors',
                        'bg-primary text-on-primary shadow-2xs' => $sort === 'latest',
                        'text-on-surface-variant hover:text-primary' => $sort !== 'latest',
                    ])
                >
                    Terbaru
                </a>
                <a
                    href="{{ route('jokes.category', ['slug' => $category->slug, 'sort' => 'popular']) }}"
                    @class([
                        'rounded-lg px-3 py-1.5 transition-colors',
                        'bg-primary text-on-primary shadow-2xs' => $sort === 'popular',
                        'text-on-surface-variant hover:text-primary' => $sort !== 'popular',
                    ])
                >
                    Terpopuler
                </a>
            </div>

            <a
                href="{{ route('home') }}#tanya-ai-hero"
                class="inline-flex min-h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95"
            >
                <svg class="h-4 w-4 text-secondary-container" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 2l2.1 5.9L20 10l-5.9 2.1L12 18l-2.1-5.9L4 10l5.9-2.1L12 2z"/>
                </svg>
                <span>Tanya AI Topik {{ $category->name }}</span>
            </a>
        </div>
    </div>

    {{-- Category Switcher Pills --}}
    <div class="mb-6 flex items-center gap-2 overflow-x-auto no-scrollbar pb-1" role="navigation" aria-label="Pilih kategori jokes">
        @foreach ($categories as $catOption)
            @php
                $isActiveCat = $catOption['slug'] === $category->slug;
                $catParams = $sort === 'popular'
                    ? ['slug' => $catOption['slug'], 'sort' => 'popular']
                    : ['slug' => $catOption['slug']];
            @endphp
            <a
                href="{{ route('jokes.category', $catParams) }}"
                @class([
                    'shrink-0 inline-flex min-h-9 items-center rounded-full px-3.5 py-1.5 text-xs font-bold transition',
                    'bg-primary text-on-primary shadow-xs' => $isActiveCat,
                    'border border-outline-variant/60 bg-surface-container-lowest text-on-surface-variant hover:border-primary/40 hover:text-primary' => ! $isActiveCat,
                ])
            >
                Jokes {{ $catOption['name'] }}
            </a>
        @endforeach
    </div>

    {{-- Paginated Jokes Grid or Category Limit Gate --}}
    @if (!empty($categoryLocked))
        <div class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 text-center ambient-shadow sm:p-8">
            <span class="inline-block rounded-full bg-secondary-fixed px-3 py-1 text-xs font-bold text-on-secondary-fixed">
                Batas Kategori Gratis Tercapai
            </span>
            <h2 class="mt-4 font-display text-xl font-extrabold text-primary sm:text-2xl">
                Maksimal {{ (int) ($publicCategoryQuota['limit'] ?? 2) }} Kategori Gratis untuk Pengunjung Publik
            </h2>
            <p class="mx-auto mt-2 max-w-lg text-sm text-on-surface-variant">
                Anda sudah mengakses {{ (int) ($publicCategoryQuota['limit'] ?? 2) }} kategori gratis hari ini. Aktifkan paket langganan atau masukkan kode token untuk membuka kategori <strong>{{ $category->name }}</strong> dan seluruh kategori lainnya!
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <button
                    type="button"
                    @click="openPremiumModal('category_limit')"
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
            </div>
        </div>
    @elseif ($jokes->count() > 0)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($jokes as $joke)
                @include('pages.partials.joke-card', [
                    'joke' => $joke,
                    'activeToken' => $activeToken,
                    'publicJokeQuota' => $publicJokeQuota ?? null,
                    'bufferedLikes' => $bufferedLikes,
                    'categoryLabel' => $category->name,
                    'categoryUrl' => null,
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
            Belum ada jokes untuk kategori <strong>{{ $category->name }}</strong>. Silakan kembali nanti atau buat jokes langsung melalui Tanya AI.
        </div>
    @endif
</section>
@endsection
