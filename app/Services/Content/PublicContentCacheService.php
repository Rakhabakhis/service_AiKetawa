<?php

namespace App\Services\Content;

use App\Models\StaticJoke;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Centralized public content cache keys, schedule-aware TTLs, and invalidation.
 */
class PublicContentCacheService
{
    public const string DAILY_JOKES_KEY = 'jokes:public:daily';

    public const string CATEGORIES_KEY = 'categories:list';

    public const string QUIZZES_PUBLIC_KEY = 'quizzes:public:list';

    public static function quizDetailKey(string $slug): string
    {
        return "quizzes:detail:{$slug}";
    }

    public function resolveScheduleAwareTtl(int $defaultSeconds = 3600): int
    {
        $nextScheduledAt = StaticJoke::query()
            ->whereNotNull('published_at')
            ->where('published_at', '>', now())
            ->orderBy('published_at')
            ->value('published_at');

        if (! $nextScheduledAt instanceof CarbonInterface) {
            $nextScheduledAt = $nextScheduledAt ? now()->parse($nextScheduledAt) : null;
        }

        if (! $nextScheduledAt) {
            return $defaultSeconds;
        }

        $secondsUntilNextPublish = max(1, (int) now()->diffInSeconds($nextScheduledAt));

        return min($defaultSeconds, $secondsUntilNextPublish);
    }

    public function invalidateCategories(): void
    {
        Cache::forget(self::CATEGORIES_KEY);
        Cache::forget(self::DAILY_JOKES_KEY);
    }

    public function invalidateJokes(): void
    {
        Cache::forget(self::DAILY_JOKES_KEY);
    }

    public function invalidateQuiz(?string $slug = null): void
    {
        Cache::forget(self::QUIZZES_PUBLIC_KEY);

        if ($slug) {
            Cache::forget(self::quizDetailKey($slug));
        }
    }
}
