@extends('layouts.app')

@section('title', 'Masukkan Token Aktif — AI Ketawa')

@section('content')
<div class="mx-auto max-w-lg px-4 pt-14 sm:px-6">
    <div class="rounded-2xl border-2 border-zinc-900 bg-white p-6 shadow-[6px_6px_0_0_#18181B] sm:p-8">
        <span class="inline-block rounded-md border border-zinc-900 bg-amber-300 px-2.5 py-1 text-xs font-extrabold uppercase tracking-wider text-zinc-950">
            Akses Khusus Pemilik Token
        </span>
        <h1 class="mt-4 text-2xl font-black text-zinc-950">Masukkan Kode Token Anda</h1>
        <p class="mt-2 text-sm leading-relaxed text-zinc-700">
            Saat ini platform sedang dalam mode akses token aktif. Masukkan kode token Anda untuk membuka seluruh konten dan fitur Tanya AI.
        </p>

        <form @submit.prevent="submitToken('{{ route('home') }}')" class="mt-6 space-y-4">
            <div>
                <label for="gate-token-code" class="block text-sm font-bold text-zinc-900">Kode Token</label>
                <input
                    id="gate-token-code"
                    name="token_code"
                    type="text"
                    x-model="tokenInput"
                    required
                    autofocus
                    autocorrect="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    enterkeyhint="done"
                    placeholder="Contoh: KTW8M2P9XQ"
                    class="mt-1.5 min-h-12 w-full rounded-xl border-2 border-zinc-900 bg-[#FAF7F0] px-4 font-mono text-base font-bold uppercase tracking-wider text-zinc-950 placeholder:font-sans placeholder:text-sm placeholder:font-normal placeholder:normal-case placeholder:tracking-normal"
                >
            </div>

            <div role="status" aria-live="polite">
                <p x-show="tokenError" x-text="tokenError" class="rounded-lg border border-rose-600 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700"></p>
            </div>

            <button
                type="submit"
                :disabled="verifying"
                class="inline-flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-zinc-900 bg-amber-400 px-5 text-base font-extrabold text-zinc-950 hover:bg-amber-300 disabled:opacity-60"
            >
                <span x-show="!verifying">Masuk ke Platform</span>
                <span x-show="verifying">Memverifikasi...</span>
            </button>
        </form>

        <div class="mt-6 border-t border-zinc-200 pt-4 text-sm text-zinc-700">
            Belum punya token?
            <a href="{{ route('faq') }}" class="font-bold text-zinc-950 underline underline-offset-4">
                Lihat info paket &amp; FAQ
            </a>
        </div>
    </div>
</div>
@endsection
