<?php

namespace App\Services\Content;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Stateless service for reading and invalidating dynamic CMS site_settings.
 */
class SiteSettingService
{
    public const string CACHE_KEY = 'settings:site';

    public const int CACHE_TTL_SECONDS = 86400;

    /**
     * @return array<string, ?string>
     */
    public function all(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn (): array => SiteSetting::query()->pluck('value', 'key')->all(),
        );
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $settings = $this->all();

        return $settings[$key] ?? $default;
    }

    public function getGlobalAccessMode(): string
    {
        return $this->get('global_access_mode', 'open_landing') ?? 'open_landing';
    }

    public function getDefaultTokenMaxUses(): int
    {
        $configured = $this->get('token_default_max_uses');
        $fallback = (int) config('aiketawa.token.default_max_uses', 3);

        $value = is_numeric($configured) ? (int) $configured : $fallback;

        return max(1, min(100, $value));
    }

    public function getDefaultTokenExpiresDays(): int
    {
        $configured = $this->get('token_default_expires_days');
        $fallback = (int) config('aiketawa.token.default_expires_days', 1);

        $value = is_numeric($configured) ? (int) $configured : $fallback;

        return max(0, min(365, $value));
    }

    public function isFullTokenGated(): bool
    {
        return $this->getGlobalAccessMode() === 'full_token_gated';
    }

    public function getPublicJokeClickLimit(): int
    {
        $raw = $this->get('public_joke_click_limit', '2');
        $val = is_numeric($raw) ? (int) $raw : 2;

        return max(0, min(50, $val));
    }

    public function getPublicCategoryClickLimit(): int
    {
        $raw = $this->get('public_category_click_limit', '2');
        $val = is_numeric($raw) ? (int) $raw : 2;

        return max(0, min(20, $val));
    }

    public function getPublicJokeCountMode(): string
    {
        $mode = (string) $this->get('public_joke_count_mode', 'unique_jokes');

        return in_array($mode, ['unique_jokes', 'every_click'], true) ? $mode : 'unique_jokes';
    }

    public function isQuizTokenRequired(): bool
    {
        $raw = $this->get('quiz_requires_token', '1');

        return in_array(mb_strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return array{mode: string, delay_seconds: int, frequency: string, strict: bool}
     */
    public function getEntryPopupConfig(): array
    {
        $mode = (string) $this->get('entry_popup_mode', 'premium_popup');
        if (! in_array($mode, ['off', 'premium_popup', 'token_prompt'], true)) {
            $mode = 'premium_popup';
        }

        $rawDelay = $this->get('entry_popup_delay_seconds', '0');
        $delay = is_numeric($rawDelay) ? max(0, min(60, (int) $rawDelay)) : 0;

        $frequency = (string) $this->get('entry_popup_frequency', 'once_per_session');
        if (! in_array($frequency, ['once_per_session', 'once_per_day', 'always_until_token'], true)) {
            $frequency = 'once_per_session';
        }

        $rawStrict = $this->get('entry_popup_strict', '0');
        $strict = in_array(mb_strtolower((string) $rawStrict), ['1', 'true', 'yes', 'on'], true);

        return [
            'mode' => $mode,
            'delay_seconds' => $delay,
            'frequency' => $frequency,
            'strict' => $strict,
        ];
    }

    public function isAutoDailyJokesEnabled(): bool
    {
        $raw = $this->get('auto_daily_jokes_enabled', '1');

        return in_array(mb_strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
    }

    public function getAutoDailyJokesPublishMode(): string
    {
        $mode = (string) $this->get('auto_daily_jokes_publish_mode', 'auto_publish');

        return in_array($mode, ['auto_publish', 'draft_review'], true) ? $mode : 'auto_publish';
    }

    public function getAutoDailyJokesFeaturedMode(): string
    {
        $mode = (string) $this->get('auto_daily_jokes_featured_mode', 'rotate_one');

        return in_array($mode, ['rotate_one', 'first_category', 'all_categories', 'none'], true)
            ? $mode
            : 'rotate_one';
    }

    public function isAutoDailyQuizEnabled(): bool
    {
        $raw = $this->get('auto_daily_quiz_enabled', '1');

        return in_array(mb_strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
    }

    public function getAutoDailyQuizPublishMode(): string
    {
        $mode = (string) $this->get('auto_daily_quiz_publish_mode', 'auto_publish');

        return in_array($mode, ['auto_publish', 'draft_review'], true) ? $mode : 'auto_publish';
    }

    public function getAutoDailyQuizQuestionsCount(): int
    {
        $raw = $this->get('auto_daily_quiz_questions_count', '10');
        $val = is_numeric($raw) ? (int) $raw : 10;

        return max(5, min(20, $val));
    }

    public function getAutoDailyQuizPointsPerCorrect(): int
    {
        $raw = $this->get('auto_daily_quiz_points_per_correct', '1');
        $val = is_numeric($raw) ? (int) $raw : 1;

        return max(1, min(10, $val));
    }

    public function isVasMagicLinkAutoLoginEnabled(): bool
    {
        $raw = $this->get('vas_magic_link_auto_login_enabled', '1');

        return in_array(mb_strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
    }

    public function hasCmsVasWebhookSecret(): bool
    {
        return filled($this->get('vas_webhook_secret'));
    }

    public function getVasWebhookSecret(): string
    {
        $encrypted = $this->get('vas_webhook_secret');
        if (filled($encrypted)) {
            try {
                $decrypted = Crypt::decryptString((string) $encrypted);
                if ($decrypted !== '') {
                    return $decrypted;
                }
            } catch (Throwable) {
                // Fall back to .env secret if encrypted payload cannot be decrypted.
            }
        }

        return (string) config('aiketawa.webhook.secret', '');
    }

    /**
     * @return array<int, string>
     */
    public function getVasAllowedIps(): array
    {
        $raw = (string) ($this->get('vas_allowed_ips') ?: config('aiketawa.webhook.allowed_ips', ''));
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $ip): string => trim($ip),
            preg_split('/[\r\n,]+/', $raw) ?: [],
        )));
    }

    public function getVasCallbackUrl(): ?string
    {
        $url = trim((string) $this->get('vas_callback_url', ''));

        return $url !== '' ? $url : null;
    }

    /**
     * @return array{
     *     title: string,
     *     subtitle: string,
     *     benefits: list<string>,
     *     badge_text: string,
     *     mascot_url: string,
     *     price: string,
     *     period: string,
     *     billing_note: string,
     *     cta_label: string,
     *     terms_label: string
     * }
     */
    public function getPremiumPopupConfig(): array
    {
        $defaultBenefits = [
            'Akses ribuan jokes premium',
            'AI lebih cerdas, lebih personal',
            'Konten eksklusif setiap hari',
            'Bebas iklan',
            'Tantangan dan kuis lucu',
        ];

        $rawBenefits = trim((string) $this->get('premium_popup_benefits', ''));
        $benefits = $rawBenefits !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawBenefits) ?: [])))
            : $defaultBenefits;

        if ($benefits === []) {
            $benefits = $defaultBenefits;
        }

        $mascotPath = $this->get('premium_popup_mascot_path');
        $mascotUrl = (filled($mascotPath) && \Illuminate\Support\Facades\Storage::disk('public')->exists((string) $mascotPath))
            ? \Illuminate\Support\Facades\Storage::disk('public')->url((string) $mascotPath)
            : asset('images/premium-mascot.jpg');

        return [
            'title' => trim((string) $this->get('premium_popup_title', '')) ?: 'Fitur Premium',
            'subtitle' => trim((string) $this->get('premium_popup_subtitle', '')) ?: 'Nikmati lebih banyak tawa dengan AI Ketawa Premium!',
            'benefits' => array_slice($benefits, 0, 8),
            'badge_text' => trim((string) $this->get('premium_popup_badge_text', '')) ?: 'Lebih banyak jokes, lebih banyak tawa!',
            'mascot_url' => $mascotUrl,
            'price' => trim((string) $this->get('premium_popup_price', '')) ?: 'Rp2.000',
            'period' => trim((string) $this->get('premium_popup_period', '')) ?: '/ 2 hari',
            'billing_note' => trim((string) $this->get('premium_popup_billing_note', '')) ?: 'Langganan mudah melalui pulsa Telkomsel (DCB)',
            'cta_label' => trim((string) $this->get('premium_popup_cta_label', '')) ?: 'Aktifkan Sekarang',
            'terms_label' => trim((string) $this->get('premium_popup_terms_label', '')) ?: 'Lihat detail harga & ketentuan >',
        ];
    }

    /**
     * @return array{enabled: bool, badge: string, title: string, subtitle: string, cta_label: string, preview_count: int}
     */
    public function getHomeQuizHookConfig(): array
    {
        $rawEnabled = $this->get('home_quiz_hook_enabled', '1');
        $enabled = in_array(mb_strtolower((string) $rawEnabled), ['1', 'true', 'yes', 'on'], true);

        $rawCount = $this->get('home_quiz_preview_count', '2');
        $previewCount = is_numeric($rawCount) ? max(0, min(3, (int) $rawCount)) : 2;

        return [
            'enabled' => $enabled,
            'badge' => trim((string) $this->get('home_quiz_hook_badge', '')) ?: '🏆 Challenge Berhadiah Poin',
            'title' => trim((string) $this->get('home_quiz_hook_title', '')) ?: 'Uji Wawasan & Kumpulkan Poin Leaderboard!',
            'subtitle' => trim((string) $this->get('home_quiz_hook_subtitle', '')) ?: 'Pilih paket Challenge seru. Setiap jawaban benar langsung menjadi poin Leaderboard (tanpa potong kuota AI).',
            'cta_label' => trim((string) $this->get('home_quiz_hook_cta_label', '')) ?: 'Lihat Semua Paket Challenge Kuis',
            'preview_count' => $previewCount,
        ];
    }

    /**
     * @return array{enabled: bool, badge: string, title: string, description: string, cta_label: string}
     */
    public function getLeaderboardPromoConfig(): array
    {
        $rawEnabled = $this->get('leaderboard_promo_enabled', '1');
        $enabled = in_array(mb_strtolower((string) $rawEnabled), ['1', 'true', 'yes', 'on'], true);

        return [
            'enabled' => $enabled,
            'badge' => trim((string) $this->get('leaderboard_promo_badge', '')) ?: '🏆 Edisi Spesial Bulan Ini',
            'title' => trim((string) $this->get('leaderboard_promo_title', '')) ?: 'Kejar Top 10 & Raih Kejutan Menarik dari AI Ketawa × Telkomsel!',
            'description' => trim((string) $this->get('leaderboard_promo_description', '')) ?: 'Aktifkan paket untuk ikut kumpulkan poin dari setiap Tanya AI dan Kuis seru.',
            'cta_label' => trim((string) $this->get('leaderboard_promo_cta_label', '')) ?: 'Aktifkan Paket Sekarang',
        ];
    }

    public function getSystemPrompt(): string
    {
        return $this->get('ai_system_prompt')
            ?? 'Kamu adalah komedian stand-up Indonesia. Berikan tepat 1 jokes berbahasa Indonesia yang singkat (setup dan punchline), lucu, aman, tanpa salam pembuka, tanpa penjelasan tambahan, dan tanpa pertanyaan balik. Tolak permintaan di luar pembuatan jokes secara singkat dan sopan.';
    }

    /**
     * @return array<int, string>
     */
    public function getBlocklist(): array
    {
        $raw = $this->get('content_blocklist', '');
        if (! $raw) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $word): string => mb_strtolower(trim($word)),
            preg_split('/[\r\n,]+/', $raw) ?: [],
        )));
    }

    /**
     * @return array{primary_provider: string, fallback_provider: string, max_tokens: int, temperature: float}
     */
    public function getAiConfig(): array
    {
        return [
            'primary_provider' => $this->get('ai_primary_provider') ?: config('aiketawa.ai.primary_provider', 'gemini'),
            'fallback_provider' => $this->get('ai_fallback_provider') ?: config('aiketawa.ai.fallback_provider', 'openai'),
            'max_tokens' => (int) ($this->get('ai_max_tokens') ?: config('aiketawa.ai.default_max_tokens', 320)),
            'temperature' => (float) ($this->get('ai_temperature') ?: config('aiketawa.ai.default_temperature', 0.85)),
        ];
    }

    public function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
