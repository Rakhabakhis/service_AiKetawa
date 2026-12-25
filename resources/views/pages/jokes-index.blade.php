@extends('layouts.app')

@section('title', 'Kategori Jokes — AI Ketawa × Telkomsel')
@section('description', 'Pilih kategori jokes favoritmu: receh, cinta, kantor, teman, hingga keluarga.')

@php
    $pastelThemes = [
        ['card' => 'bg-pastel-sky border-sky-200/70', 'icon_bg' => 'bg-white text-primary', 'sub' => 'Bikin ngakak dadakan'],
        ['card' => 'bg-pastel-peach border-orange-200/70', 'icon_bg' => 'bg-white text-tertiary-container', 'sub' => 'Baper tapi kocak'],
        ['card' => 'bg-pastel-lavender border-purple-200/70', 'icon_bg' => 'bg-white text-primary-container', 'sub' => 'Relate sama deadline'],
        ['card' => 'bg-pastel-mint border-emerald-200/70', 'icon_bg' => 'bg-white text-primary', 'sub' => 'Cocok buat tongkrongan'],
        ['card' => 'bg-surface-container border-outline-variant/50', 'icon_bg' => 'bg-white text-primary', 'sub' => 'Hangat & penuh tawa'],
    ];

    $totalCategories = count($categories);
    $totalJokes = array_sum(array_map(static fn (array $c): int => (int) ($c['total'] ?? 0), $categories));
@endphp

@section('content')
<section class="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6">
    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('home') }}" class="mb-2 inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/>
                </svg>
                <span>Kembali ke Beranda</span>
            </a>
            <h1 class="font-display text-2xl font-extrabold tracking-tight text-on-surface sm:text-3xl">
                😂 Pilih Kategori Jokes
            </h1>
            <p class="mt-1 text-xs text-on-surface-variant sm:text-sm">
                Pilih topik jokes yang ingin kamu baca hari ini. Tersedia {{ number_format($totalJokes, 0, ',', '.') }} jokes di {{ $totalCategories }} kategori pilihan.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a
                href="{{ route('jokes.favorites') }}"
                class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl border border-outline-variant/70 bg-surface-container-lowest px-3.5 py-2 text-xs font-bold text-primary shadow-2xs transition hover:bg-surface-container"
            >
                <span>❤️ Konten Favorit</span>
            </a>
            <a
                href="{{ route('home') }}#tanya-ai-hero"
                class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-on-primary shadow-xs transition hover:bg-primary-container active:scale-95"
            >
                <svg class="h-4 w-4 text-secondary-container" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 2l2.1 5.9L20 10l-5.9 2.1L12 18l-2.1-5.9L4 10l5.9-2.1L12 2z"/>
                </svg>
                <span>Tanya AI</span>
            </a>
        </div>
    </div>

    @if ($activeToken === null && is_array($publicCategoryQuota))
        <div class="mb-5 flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-2xs sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="mb-1 flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-secondary-fixed px-2.5 py-0.5 text-[11px] font-bold text-on-secondary-fixed">
                        Mode Publik Gratis
                    </span>
                    <span class="rounded-full bg-primary-fixed px-2.5 py-0.5 text-[11px] font-bold text-primary tabular-nums">
                        {{ (int) $publicCategoryQuota['remaining'] > 0
                            ? "Sisa {$publicCategoryQuota['remaining']}/{$publicCategoryQuota['limit']} kategori gratis hari ini"
                            : "Batas {$publicCategoryQuota['limit']}/{$publicCategoryQuota['limit']} kategori gratis tercapai" }}
                    </span>
                </div>
                <p class="text-xs text-on-surface-variant">
                    Aktifkan paket atau masukkan kode token untuk membuka seluruh kategori &amp; membaca jokes tanpa batas.
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <button type="button" @click="openPremiumModal('category_limit')" class="inline-flex min-h-9 cursor-pointer items-center rounded-xl bg-[#E1062C] px-3.5 text-xs font-extrabold text-white">Aktifkan Paket</button>
                <button type="button" @click="openTokenModal()" class="inline-flex min-h-9 cursor-pointer items-center rounded-xl bg-primary px-3.5 text-xs font-bold text-white">Masukkan Token</button>
            </div>
        </div>
    @endif

    @if ($totalCategories > 0)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($categories as $idx => $cat)
                @php
                    $theme = $pastelThemes[$idx % count($pastelThemes)];
                    $isBlocked = (bool) ($cat['is_quota_blocked'] ?? false);
                    $isUnlocked = (bool) ($cat['is_unlocked'] ?? false);
                @endphp
                <a
                    href="{{ $cat['url'] }}"
                    @if ($isBlocked) @click.prevent="openPremiumModal('category_limit')" @endif
                    class="group flex flex-col justify-between rounded-2xl border p-5 shadow-2xs transition hover:-translate-y-0.5 hover:shadow-sm active:scale-95 {{ $theme['card'] }}"
                >
                    <div>
                        <div class="mb-3.5 flex items-center justify-between gap-2">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl shadow-2xs {{ $theme['icon_bg'] }}">
                                @if (!empty($cat['image_path']))
                                    <img src="{{ asset('storage/' . $cat['image_path']) }}" alt="{{ $cat['name'] }}" class="h-7 w-7 rounded object-cover">
                                @else
                                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M8.5 14.5c.8 1.5 2.1 2.2 3.5 2.2s2.7-.7 3.5-2.2"/><circle cx="9" cy="10" r="1" fill="currentColor"/><circle cx="15" cy="10" r="1" fill="currentColor"/>
                                    </svg>
                                @endif
                            </div>

                            <div class="flex items-center gap-1.5">
                                @if ($isBlocked)
                                    <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-bold text-on-surface-variant">
                                        🔒 Terkunci
                                    </span>
                                @elseif ($activeToken === null && $isUnlocked)
                                    <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-bold text-green-800">
                                        ✓ Terbuka
                                    </span>
                                @endif
                                <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-[11px] font-extrabold text-primary tabular-nums">
                                    {{ (int) $cat['total'] }} Jokes
                                </span>
                            </div>
                        </div>

                        <h2 class="font-display text-lg font-bold text-on-surface group-hover:text-primary">
                            Jokes {{ $cat['name'] }}
                        </h2>
                        <p class="mt-1 text-xs leading-relaxed text-on-surface-variant">
                            {{ $cat['sample_preview'] ?: $theme['sub'] }}
                        </p>
                    </div>

                    <div class="mt-4 flex items-center justify-between border-t border-black/10 pt-3 text-xs">
                        <span class="font-semibold text-on-surface-variant tabular-nums">
                            👍 {{ number_format((int) $cat['total_likes'], 0, ',', '.') }} suka
                        </span>
                        <span class="inline-flex items-center gap-1 font-extrabold text-primary group-hover:underline">
                            <span>{{ $isBlocked ? 'Buka Dengan Token' : 'Lihat Jokes' }}</span>
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/>
                            </svg>
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @else
        <div class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-6 text-center text-sm text-on-surface-variant">
            Kategori jokes belum tersedia. Admin dapat menambahkan kategori melalui CMS Filament.
        </div>
    @endif
</section>
@endsection
