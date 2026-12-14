<?php

namespace App\Services\Content;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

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

    public function isFullTokenGated(): bool
    {
        return $this->getGlobalAccessMode() === 'full_token_gated';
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
