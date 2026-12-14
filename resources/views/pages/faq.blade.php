@extends('layouts.app')

@section('title', 'FAQ & Aktivasi Paket — AI Ketawa')

@section('content')
<div class="mx-auto max-w-3xl px-4 pt-8 pb-6 sm:px-6" id="faq">
    <h1 class="font-display text-3xl font-extrabold text-primary sm:text-4xl">FAQ &amp; Cara Aktivasi Paket</h1>
    <p class="mt-2 text-sm text-on-surface-variant sm:text-base">Informasi seputar kode token, kuota Tanya AI, dan paket langganan resmi.</p>

    <section class="mt-7 rounded-2xl bg-gradient-to-br from-primary-container to-primary p-6 text-on-primary shadow-md">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-secondary-container px-3 py-0.5 text-[11px] font-bold text-on-secondary-fixed">
            Telkomsel Co-Brand
        </span>
        <h2 class="mt-3 font-display text-xl font-extrabold text-white">{{ $packageInfo['title'] ?? 'Paket Token AI Ketawa' }}</h2>
        <p class="mt-1 text-sm font-semibold text-primary-fixed sm:text-base">{{ $packageInfo['price_label'] ?? 'Mulai Rp5.000 / 3x Generate AI' }}</p>
        <div class="mt-5 flex flex-wrap gap-3">
            <a
                href="{{ $packageInfo['activation_url'] ?? '#' }}"
                class="inline-flex min-h-11 items-center rounded-xl bg-secondary-container px-5 text-sm font-extrabold text-on-secondary-fixed transition hover:brightness-95"
            >
                Aktivasi Paket Sekarang
            </a>
            <button
                type="button"
                @click="openTokenModal()"
                class="inline-flex min-h-11 cursor-pointer items-center rounded-xl border border-white/30 bg-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/25"
            >
                Sudah Punya Token? Masukkan Di Sini
            </button>
        </div>
    </section>

    <section class="mt-9 space-y-3">
        <h2 class="font-display text-xl font-bold text-on-surface">Pertanyaan Umum</h2>
        @foreach ($faqItems as $item)
            <details class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-2xs">
                <summary class="cursor-pointer font-bold text-on-surface">{{ $item['question'] ?? '' }}</summary>
                <p class="mt-2.5 text-sm leading-relaxed text-on-surface-variant">{{ $item['answer'] ?? '' }}</p>
            </details>
        @endforeach
    </section>
</div>
@endsection
