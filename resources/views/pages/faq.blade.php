@extends('layouts.app')

@section('title', 'FAQ & Aktivasi Paket — AI Ketawa')

@section('content')
<div class="mx-auto max-w-3xl px-4 pt-10 sm:px-6">
    <h1 class="text-3xl font-black text-zinc-950 sm:text-4xl">FAQ &amp; Cara Aktivasi Paket</h1>
    <p class="mt-2 text-base text-zinc-700">Informasi seputar kode token, kuota Tanya AI, dan paket langganan resmi.</p>

    <section class="mt-8 rounded-2xl border-2 border-zinc-900 bg-amber-300 p-6 shadow-[6px_6px_0_0_#18181B]">
        <h2 class="text-xl font-extrabold text-zinc-950">{{ $packageInfo['title'] ?? 'Paket Token AI Ketawa' }}</h2>
        <p class="mt-1.5 text-base font-bold text-zinc-900">{{ $packageInfo['price_label'] ?? 'Mulai Rp5.000 / 3x Generate AI' }}</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <a
                href="{{ $packageInfo['activation_url'] ?? '#' }}"
                class="inline-flex min-h-12 items-center rounded-xl border-2 border-zinc-900 bg-zinc-950 px-5 text-sm font-extrabold text-[#FAF7F0] hover:bg-zinc-800"
            >
                Aktivasi Paket Sekarang
            </a>
            <button
                type="button"
                @click="openTokenModal()"
                class="inline-flex min-h-12 items-center rounded-xl border-2 border-zinc-900 bg-white px-5 text-sm font-extrabold text-zinc-950 hover:bg-zinc-100"
            >
                Sudah Punya Token? Masukkan Di Sini
            </button>
        </div>
    </section>

    <section class="mt-10 space-y-4">
        <h2 class="text-xl font-extrabold text-zinc-950">Pertanyaan Umum</h2>
        @foreach ($faqItems as $item)
            <details class="rounded-xl border-2 border-zinc-900 bg-white p-4">
                <summary class="cursor-pointer font-bold text-zinc-950">{{ $item['question'] ?? '' }}</summary>
                <p class="mt-2.5 text-sm leading-relaxed text-zinc-700">{{ $item['answer'] ?? '' }}</p>
            </details>
        @endforeach
    </section>
</div>
@endsection
