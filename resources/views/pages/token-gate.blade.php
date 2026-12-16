@extends('layouts.app')

@section('title', 'Masukkan Token Aktif — AI Ketawa')

@section('content')
<div class="mx-auto max-w-lg px-4 pt-10 pb-6 sm:px-6">
    <div class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 ambient-shadow sm:p-8">
        <span class="inline-block rounded-full bg-secondary-fixed px-3 py-1 text-xs font-bold text-on-secondary-fixed">
            Akses Khusus Pemilik Token
        </span>
        <h1 class="mt-4 font-display text-2xl font-extrabold text-primary">Masukkan Kode Token Anda</h1>
        <p class="mt-2 text-sm leading-relaxed text-on-surface-variant">
            Saat ini platform sedang dalam mode akses token aktif. Masukkan kode token Anda untuk membuka seluruh konten dan fitur Tanya AI.
        </p>

        @if (request()->query('token_link_error') === '1')
            <p class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                Link akses token tidak valid, sudah habis kuotanya, atau sudah kedaluwarsa. Silakan masukkan kode token aktif lain.
            </p>
        @endif

        <form @submit.prevent="submitToken('{{ route('home') }}')" class="mt-6 space-y-4">
            <div>
                <label for="gate-token-code" class="block text-sm font-bold text-on-surface">Kode Token</label>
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
                    class="mt-1.5 min-h-12 w-full rounded-xl border border-outline-variant bg-surface-container-low px-4 font-mono text-base font-bold uppercase tracking-wider text-on-surface placeholder:font-sans placeholder:text-sm placeholder:font-normal placeholder:normal-case placeholder:tracking-normal focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none"
                >
            </div>

            <div role="status" aria-live="polite">
                <p x-show="tokenError" x-text="tokenError" class="rounded-xl border border-rose-300 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700"></p>
            </div>

            <button
                type="submit"
                :disabled="verifying"
                class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-xl bg-primary px-5 text-base font-extrabold text-on-primary transition hover:bg-primary-container disabled:opacity-60"
            >
                <span x-show="!verifying">Masuk ke Platform</span>
                <span x-show="verifying">Memverifikasi...</span>
            </button>
        </form>

        <div class="mt-6 border-t border-outline-variant/40 pt-4 text-sm text-on-surface-variant">
            Belum punya token?
            <a href="{{ route('faq') }}" class="font-bold text-primary underline underline-offset-4">
                Lihat info paket &amp; FAQ
            </a>
        </div>
    </div>
</div>
@endsection
