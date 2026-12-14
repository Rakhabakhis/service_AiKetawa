@php
    $tokenPayload = $activeToken ? [
        'code' => $activeToken->code,
        'status' => $activeToken->status->value,
        'status_label' => $activeToken->status->label(),
        'max_uses' => $activeToken->max_uses,
        'used_count' => $activeToken->used_count,
        'remaining_uses' => $activeToken->remainingUses(),
        'expires_at' => $activeToken->expires_at?->toIso8601String(),
    ] : null;
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Ketawa — Generator Jokes AI & Hiburan Segar')</title>
    <meta name="description" content="@yield('description', 'Bikin jokes receh, satir kantoran, hingga tebak-tebakan lucu dalam hitungan detik bersama AI Ketawa.')">

    {{-- Open Graph Meta Tags --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="AI Ketawa">
    <meta property="og:title" content="@yield('og_title', 'AI Ketawa — Generator Jokes AI & Hiburan Segar')">
    <meta property="og:description" content="@yield('og_description', 'Platform hiburan jokes AI berbahasa Indonesia, jokes harian, dan tantangan lucu.')">
    <meta property="og:url" content="{{ url()->current() }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="min-h-screen bg-[#FAF7F0] text-[#18181B] antialiased selection:bg-amber-300 selection:text-zinc-950"
    x-data="aiKetawaApp({
        token: @js($tokenPayload),
        promptMaxLength: {{ (int) config('aiketawa.ai.prompt_max_length', 300) }},
        packageActivationUrl: @js($packageInfo['activation_url'] ?? route('faq'))
    })"
>
    <header class="border-b-2 border-zinc-900 bg-[#FAF7F0]">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 font-extrabold tracking-tight text-zinc-950">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border-2 border-zinc-900 bg-amber-400 text-base font-black">AK</span>
                <span class="text-xl">AI Ketawa</span>
            </a>

            <nav aria-label="Navigasi utama" class="flex flex-wrap items-center gap-2 sm:gap-3">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-zinc-800 hover:bg-zinc-900/5">
                    Beranda
                </a>
                <a href="{{ route('faq') }}" class="inline-flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-zinc-800 hover:bg-zinc-900/5">
                    FAQ &amp; Paket
                </a>

                <template x-if="token">
                    <button
                        type="button"
                        @click="openStatusModal()"
                        class="inline-flex min-h-11 items-center gap-2 rounded-lg border-2 border-zinc-900 bg-amber-300 px-3.5 text-sm font-bold text-zinc-950 transition hover:bg-amber-400"
                    >
                        <span>Cek Status</span>
                        <span class="rounded bg-zinc-950 px-1.5 py-0.5 text-xs font-bold text-amber-300" x-text="`${token.remaining_uses}/${token.max_uses}`"></span>
                    </button>
                </template>

                <template x-if="!token">
                    <button
                        type="button"
                        @click="openTokenModal()"
                        class="inline-flex min-h-11 items-center rounded-lg border-2 border-zinc-900 bg-zinc-900 px-4 text-sm font-bold text-[#FAF7F0] transition hover:bg-zinc-800"
                    >
                        Masukkan Token
                    </button>
                </template>
            </nav>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="mt-16 border-t-2 border-zinc-900 bg-[#F3EFE4]">
        <div class="mx-auto flex max-w-5xl flex-col gap-3 px-4 py-8 text-sm text-zinc-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p class="font-semibold text-zinc-900">AI Ketawa — Hiburan cepat, langsung punchline.</p>
            <div class="flex items-center gap-4">
                <a href="{{ route('home') }}" class="underline decoration-zinc-400 underline-offset-4 hover:text-zinc-950">Beranda</a>
                <a href="{{ route('faq') }}" class="underline decoration-zinc-400 underline-offset-4 hover:text-zinc-950">FAQ &amp; Aktivasi Paket</a>
            </div>
        </div>
    </footer>

    {{-- Modal Input Kode Token --}}
    <dialog
        x-ref="tokenDialog"
        closedby="any"
        aria-labelledby="token-modal-title"
        class="m-auto w-[min(92vw,28rem)] rounded-2xl border-2 border-zinc-900 bg-[#FAF7F0] p-6 text-zinc-950 shadow-[6px_6px_0_0_#18181B]"
    >
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 id="token-modal-title" class="text-xl font-extrabold">Masukkan Kode Token</h2>
                <p class="mt-1 text-sm text-zinc-600">Gunakan 1 kode token aktif untuk 3x generate jokes AI &amp; akses konten eksklusif.</p>
            </div>
            <button
                type="button"
                @click="closeTokenModal()"
                aria-label="Tutup dialog"
                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border-2 border-zinc-900 bg-white font-bold hover:bg-zinc-100"
            >
                &times;
            </button>
        </div>

        <form @submit.prevent="submitToken()" class="mt-5 space-y-4">
            <div>
                <label for="modal-token-code" class="block text-sm font-bold text-zinc-900">Kode Token</label>
                <input
                    id="modal-token-code"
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
                    class="mt-1.5 min-h-12 w-full rounded-xl border-2 border-zinc-900 bg-white px-4 font-mono text-base font-bold uppercase tracking-wider text-zinc-950 placeholder:font-sans placeholder:text-sm placeholder:font-normal placeholder:normal-case placeholder:tracking-normal placeholder:text-zinc-400"
                >
            </div>

            <div role="status" aria-live="polite">
                <p x-show="tokenError" x-text="tokenError" class="rounded-lg border border-rose-600 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700"></p>
            </div>

            <div class="flex flex-col gap-2.5 sm:flex-row">
                <button
                    type="submit"
                    :disabled="verifying"
                    class="inline-flex min-h-12 flex-1 items-center justify-center rounded-xl border-2 border-zinc-900 bg-amber-400 px-4 text-sm font-extrabold text-zinc-950 transition hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <span x-show="!verifying">Aktifkan Token</span>
                    <span x-show="verifying">Memeriksa...</span>
                </button>

                <a
                    :href="packageActivationUrl"
                    class="inline-flex min-h-12 items-center justify-center rounded-xl border-2 border-zinc-900 bg-white px-4 text-sm font-bold text-zinc-900 transition hover:bg-zinc-100"
                >
                    Aktivasi Paket
                </a>
            </div>
        </form>
    </dialog>

    {{-- Modal Cek Status Token --}}
    <dialog
        x-ref="statusDialog"
        closedby="any"
        aria-labelledby="status-modal-title"
        class="m-auto w-[min(92vw,28rem)] rounded-2xl border-2 border-zinc-900 bg-[#FAF7F0] p-6 text-zinc-950 shadow-[6px_6px_0_0_#18181B]"
    >
        <div class="flex items-start justify-between gap-4">
            <h2 id="status-modal-title" class="text-xl font-extrabold">Status Token Aktif</h2>
            <button
                type="button"
                @click="closeStatusModal()"
                aria-label="Tutup dialog"
                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border-2 border-zinc-900 bg-white font-bold hover:bg-zinc-100"
            >
                &times;
            </button>
        </div>

        <template x-if="token">
            <div class="mt-4 space-y-4">
                <div class="rounded-xl border-2 border-zinc-900 bg-white p-4">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-zinc-500">Kode Token</span>
                        <span class="rounded-md border border-zinc-900 bg-amber-300 px-2 py-0.5 text-xs font-bold text-zinc-950" x-text="token.status_label"></span>
                    </div>
                    <p class="mt-1 font-mono text-xl font-black tracking-wider text-zinc-950" x-text="token.code"></p>

                    <div class="mt-4 grid grid-cols-2 gap-3 border-t border-zinc-200 pt-3 text-sm">
                        <div>
                            <span class="block text-xs text-zinc-500">Sisa Kuota AI</span>
                            <span class="font-extrabold text-zinc-950" x-text="`${token.remaining_uses} / ${token.max_uses}`"></span>
                        </div>
                        <div>
                            <span class="block text-xs text-zinc-500">Masa Berlaku</span>
                            <span class="font-semibold text-zinc-900" x-text="token.expires_at ? new Date(token.expires_at).toLocaleDateString('id-ID') : 'Tanpa batas'"></span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-2.5 sm:flex-row">
                    <button
                        type="button"
                        @click="closeStatusModal(); openTokenModal();"
                        class="inline-flex min-h-12 flex-1 items-center justify-center rounded-xl border-2 border-zinc-900 bg-amber-400 px-4 text-sm font-extrabold text-zinc-950 hover:bg-amber-300"
                    >
                        Ganti Kode Token
                    </button>
                    <button
                        type="button"
                        @click="logoutToken()"
                        :disabled="loggingOut"
                        class="inline-flex min-h-12 items-center justify-center rounded-xl border-2 border-zinc-900 bg-white px-4 text-sm font-bold text-rose-700 hover:bg-rose-50 disabled:opacity-60"
                    >
                        Keluar
                    </button>
                </div>
            </div>
        </template>
    </dialog>
</body>
</html>
