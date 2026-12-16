@php
    $isTokenOnlyLocked = $joke->access_level === \App\Enums\AccessLevel::TokenActive && $activeToken === null;
    $unlockedIds = is_array($publicJokeQuota['unlocked_ids'] ?? null)
        ? array_map('intval', $publicJokeQuota['unlocked_ids'])
        : [];
    $isPublicTeaserLocked = $activeToken === null && ! $isTokenOnlyLocked && ! in_array($joke->id, $unlockedIds, true);
    $displayLikes = (int) $joke->likes_count + (int) ($bufferedLikes[$joke->id] ?? 0);
    $detailUrl = route('jokes.show', ['slug' => $joke->slug]);
    $shareUrl = 'https://wa.me/?text=' . urlencode($joke->content . "\n\nBaca jokes lainnya di AI Ketawa: " . $detailUrl);
    $badgeLabel = $categoryLabel ?? ($joke->category?->name ?? 'Umum');
    $badgeHref = $categoryUrl ?? ($joke->category?->slug ? route('jokes.category', ['slug' => $joke->category->slug]) : null);
@endphp

<article
    x-data="{
        item: {
            id: {{ $joke->id }},
            locked: {{ $isPublicTeaserLocked ? 'true' : 'false' }},
            content: @js($isPublicTeaserLocked || $isTokenOnlyLocked ? '' : $joke->content),
            detail_url: @js($detailUrl),
            share_url: @js($isPublicTeaserLocked || $isTokenOnlyLocked ? '' : $shareUrl),
            _unlocking: false
        }
    }"
    class="flex flex-col justify-between rounded-2xl border border-outline-variant/45 bg-surface-container-lowest p-5 shadow-xs"
>
    <div>
        <div class="mb-3 flex items-center justify-between gap-2">
            @if ($badgeHref)
                <a href="{{ $badgeHref }}" class="rounded-full bg-surface-container px-2.5 py-0.5 text-[11px] font-bold text-primary hover:bg-primary-fixed transition-colors">
                    {{ $badgeLabel }}
                </a>
            @else
                <span class="rounded-full bg-surface-container px-2.5 py-0.5 text-[11px] font-bold text-primary">
                    {{ $badgeLabel }}
                </span>
            @endif

            @if ($joke->is_daily_featured)
                <span class="rounded-full bg-secondary-fixed px-2.5 py-0.5 text-[10px] font-bold text-on-secondary-fixed">
                    🔥 Pilihan Hari Ini
                </span>
            @endif
        </div>

        @if ($isTokenOnlyLocked)
            <div class="rounded-xl border border-dashed border-outline-variant bg-surface-container-low p-4">
                <p class="text-xs font-bold text-primary">Konten Eksklusif Pemilik Token Aktif</p>
                <p class="mt-1 text-xs text-on-surface-variant">Aktifkan paket atau masukkan kode token aktif untuk membaca jokes ini.</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button
                        type="button"
                        @click="openPremiumModal('token_only')"
                        class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-[#E1062C] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#b80523]"
                    >
                        Lihat Paket Premium
                    </button>
                    <button
                        type="button"
                        @click="openTokenModal()"
                        class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-primary px-3 py-1.5 text-xs font-bold text-on-primary hover:bg-primary-container"
                    >
                        Masukkan Token
                    </button>
                </div>
            </div>
        @else
            <template x-if="item.locked">
                <p class="text-sm font-medium leading-relaxed text-on-surface-variant">
                    "{{ \Illuminate\Support\Str::limit($joke->content, 78, '...') }}"
                </p>
            </template>
            <template x-if="!item.locked">
                <p class="whitespace-pre-line text-sm font-medium leading-relaxed text-on-surface sm:text-base" x-text="'\u201C' + item.content + '\u201D'"></p>
            </template>
        @endif
    </div>

    @if (! $isTokenOnlyLocked)
        <template x-if="item.locked">
            <div class="mt-4 flex items-center justify-between border-t border-outline-variant/30 pt-3">
                <span class="text-xs font-semibold text-on-surface-variant tabular-nums">{{ $displayLikes }} suka</span>
                <button
                    type="button"
                    @click="unlockPublicJoke(item)"
                    :disabled="item._unlocking"
                    class="inline-flex min-h-9 cursor-pointer items-center rounded-lg bg-primary px-3.5 py-1.5 text-xs font-bold text-white transition hover:bg-primary-container disabled:opacity-60"
                >
                    <span x-text="item._unlocking ? 'Membuka...' : 'Baca Selengkapnya'"></span>
                </button>
            </div>
        </template>

        <template x-if="!item.locked">
            <div class="mt-4 flex items-center justify-between border-t border-outline-variant/30 pt-3">
                <button
                    type="button"
                    x-data="jokeLikeButton({{ $joke->id }}, {{ $displayLikes }})"
                    @click="toggleLike()"
                    :aria-pressed="liked"
                    class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-bold transition"
                    :class="liked ? 'bg-secondary-fixed text-on-secondary-fixed' : 'text-on-surface-variant hover:bg-surface-container-low'"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 10v11H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h3Zm3 11h6.5a2 2 0 0 0 1.94-1.52l1.2-5A2 2 0 0 0 17.7 12H13V6.5a2.5 2.5 0 0 0-2.5-2.5L7 10v11Z"/>
                    </svg>
                    <span x-text="`${count} suka`"></span>
                </button>

                <div class="flex items-center gap-2">
                    <a
                        :href="item.detail_url"
                        class="px-2 py-1 text-xs font-semibold text-on-surface-variant hover:text-primary"
                    >
                        Detail
                    </a>
                    <a
                        :href="item.share_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-primary-fixed px-3 py-1.5 text-xs font-bold text-primary transition hover:brightness-95"
                    >
                        Bagikan
                    </a>
                </div>
            </div>
        </template>
    @endif
</article>
