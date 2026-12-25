<?php

namespace App\Services\Content;

use App\Enums\AccessLevel;
use App\Models\Category;
use App\Models\Quiz;
use App\Models\StaticJoke;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Centralized public content cache keys, schedule-aware TTLs, and invalidation.
 * Stores only plain arrays in Redis to stay compliant with Laravel 13's serializable_classes=false hardening.
 */
class PublicContentCacheService
{
    public const string DAILY_JOKES_KEY = 'jokes:public:daily';

    public const string CATEGORY_FEED_KEY = 'jokes:public:category-feed';

    public const string CATEGORIES_KEY = 'categories:list';

    public const string QUIZZES_PUBLIC_KEY = 'quizzes:public:list';

    public static function quizDetailKey(string $slug): string
    {
        return "quizzes:detail:{$slug}";
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string, image_path: ?string}>
     */
    public function getCategories(): array
    {
        return $this->rememberWithStampedeLock(
            self::CATEGORIES_KEY,
            3600,
            fn (): array => Category::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'image_path'])
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'image_path' => $category->image_path,
                ])
                ->all(),
        );
    }

    /**
     * Returns bounded published public jokes grouped by category (window-capped at N per category)
     * plus total published count per category in 2 indexed queries + stampede-protected Redis cache.
     *
     * @return array<int, array{total: int, jokes: array<int, array<string, mixed>>}>
     */
    public function getCategoryJokesFeed(int $perCategoryLimit = 4): array
    {
        $limit = max(1, min(10, $perCategoryLimit));
        $ttl = $this->resolveScheduleAwareTtl(3600);

        return $this->rememberWithStampedeLock(
            self::CATEGORY_FEED_KEY . ":{$limit}",
            $ttl,
            function () use ($limit): array {
                $categories = $this->getCategories();
                if ($categories === []) {
                    return [];
                }

                $now = now();
                $publicAccess = AccessLevel::Public->value;

                $statsByCategory = StaticJoke::query()
                    ->where('access_level', $publicAccess)
                    ->whereNotNull('published_at')
                    ->where('published_at', '<=', $now)
                    ->selectRaw('category_id, COUNT(*) as aggregate, COALESCE(SUM(likes_count), 0) as total_likes')
                    ->groupBy('category_id')
                    ->get()
                    ->keyBy('category_id');

                $rankedSql = '
                    SELECT id, category_id, slug, content, likes_count, published_at
                    FROM (
                        SELECT
                            id,
                            category_id,
                            slug,
                            content,
                            likes_count,
                            published_at,
                            ROW_NUMBER() OVER (PARTITION BY category_id ORDER BY published_at DESC, id DESC) AS rn
                        FROM static_jokes
                        WHERE access_level = ?
                          AND published_at IS NOT NULL
                          AND published_at <= ?
                    ) ranked
                    WHERE rn <= ?
                    ORDER BY category_id ASC, published_at DESC, id DESC
                ';

                $rows = DB::select($rankedSql, [$publicAccess, $now, $limit]);

                $grouped = [];
                foreach ($rows as $row) {
                    $catId = (int) $row->category_id;
                    $grouped[$catId][] = [
                        'id' => (int) $row->id,
                        'slug' => (string) $row->slug,
                        'content' => (string) $row->content,
                        'likes_count' => (int) $row->likes_count,
                        'published_at' => $row->published_at ? (string) $row->published_at : null,
                    ];
                }

                $feed = [];
                foreach ($categories as $category) {
                    $catId = (int) $category['id'];
                    $stats = $statsByCategory->get($catId);
                    $feed[$catId] = [
                        'total' => (int) ($stats->aggregate ?? 0),
                        'total_likes' => (int) ($stats->total_likes ?? 0),
                        'jokes' => $grouped[$catId] ?? [],
                    ];
                }

                return $feed;
            },
        );
    }

    /**
     * @return array{featured: array<int, array<string, mixed>>, favorites: array<int, array<string, mixed>>}
     */
    public function getDailyAndFavoriteJokes(): array
    {
        $ttl = $this->resolveScheduleAwareTtl(3600);

        $mapJoke = static fn (StaticJoke $joke): array => [
            'id' => $joke->id,
            'slug' => $joke->slug,
            'category' => $joke->category?->name,
            'content' => $joke->content,
            'likes_count' => (int) $joke->likes_count,
            'published_at' => $joke->published_at?->toIso8601String(),
        ];

        return $this->rememberWithStampedeLock(
            self::DAILY_JOKES_KEY,
            $ttl,
            fn (): array => [
                'featured' => StaticJoke::query()
                    ->with('category:id,name')
                    ->published()
                    ->dailyFeatured()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('published_at')
                    ->limit(3)
                    ->get()
                    ->map($mapJoke)
                    ->all(),
                'favorites' => StaticJoke::query()
                    ->with('category:id,name')
                    ->published()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('likes_count')
                    ->orderByDesc('published_at')
                    ->limit(6)
                    ->get()
                    ->map($mapJoke)
                    ->all(),
            ],
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPublishedQuizzes(bool $publicOnly = false): array
    {
        $cacheKey = $publicOnly ? self::QUIZZES_PUBLIC_KEY : self::QUIZZES_PUBLIC_KEY . ':all';

        return Cache::remember(
            $cacheKey,
            3600,
            fn (): array => Quiz::query()
                ->withCount('questions')
                ->where('is_published', true)
                ->when($publicOnly, fn ($q) => $q->where('access_level', AccessLevel::Public))
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Quiz $quiz): array => [
                    'id' => $quiz->id,
                    'slug' => $quiz->slug,
                    'title' => $quiz->title,
                    'theme' => $quiz->theme,
                    'description' => $quiz->description,
                    'quiz_type' => $quiz->quiz_type->value,
                    'quiz_type_label' => $quiz->quiz_type->label(),
                    'points_per_correct' => max(1, (int) $quiz->points_per_correct),
                    'access_level' => $quiz->access_level->value,
                    'is_public' => $quiz->access_level === AccessLevel::Public,
                    'is_auto_generated' => (bool) $quiz->is_auto_generated,
                    'generated_for_date' => $quiz->generated_for_date?->toDateString(),
                    'questions_count' => (int) $quiz->questions_count,
                ])
                ->all(),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getQuizDetailBySlug(string $slug): ?array
    {
        return Cache::remember(
            self::quizDetailKey($slug),
            3600,
            function () use ($slug): ?array {
                $quiz = Quiz::query()
                    ->with('questions')
                    ->where('slug', $slug)
                    ->where('is_published', true)
                    ->first();

                if (! $quiz) {
                    return null;
                }

                return [
                    'id' => $quiz->id,
                    'slug' => $quiz->slug,
                    'title' => $quiz->title,
                    'theme' => $quiz->theme,
                    'description' => $quiz->description,
                    'quiz_type' => $quiz->quiz_type->value,
                    'quiz_type_label' => $quiz->quiz_type->label(),
                    'points_per_correct' => max(1, (int) $quiz->points_per_correct),
                    'access_level' => $quiz->access_level->value,
                    'is_token_active' => $quiz->access_level === AccessLevel::TokenActive,
                    'is_auto_generated' => (bool) $quiz->is_auto_generated,
                    'generated_for_date' => $quiz->generated_for_date?->toDateString(),
                    'results_json' => $quiz->results_json ?? [],
                    'questions' => $quiz->questions->map(fn ($question): array => [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'options_json' => $question->options_json ?? [],
                        'order_index' => $question->order_index,
                    ])->values()->all(),
                ];
            },
        );
    }

    /**
     * Removes answer key flags (`is_correct`) before sending quiz questions to browser or public APIs.
     *
     * @param  array<int, array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    public static function stripAnswerKeys(array $questions): array
    {
        return array_values(array_map(static function (array $q): array {
            $opts = is_array($q['options_json'] ?? null) ? $q['options_json'] : [];
            $sanitizedOpts = array_values(array_map(static function (mixed $opt): array {
                if (! is_array($opt)) {
                    return ['label' => (string) $opt];
                }
                unset($opt['is_correct']);

                return $opt;
            }, $opts));

            return [
                'id' => $q['id'],
                'question_text' => $q['question_text'],
                'options_json' => $sanitizedOpts,
                'order_index' => $q['order_index'] ?? 0,
            ];
        }, $questions));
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
        Cache::forget(self::CATEGORY_FEED_KEY . ':4');
    }

    public function invalidateJokes(): void
    {
        Cache::forget(self::DAILY_JOKES_KEY);
        Cache::forget(self::CATEGORY_FEED_KEY . ':4');
    }

    /**
     * Prevents cache stampede (thundering herd) under high traffic by letting only one request rebuild on miss.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function rememberWithStampedeLock(string $key, int $ttlSeconds, callable $callback): mixed
    {
        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        $lock = Cache::lock("lock:{$key}", 5);

        try {
            return $lock->block(3, function () use ($key, $ttlSeconds, $callback) {
                $again = Cache::get($key);
                if ($again !== null) {
                    return $again;
                }

                $value = $callback();
                Cache::put($key, $value, $ttlSeconds);

                return $value;
            });
        } catch (LockTimeoutException) {
            return $callback();
        }
    }

    public function invalidateQuiz(?string $slug = null): void
    {
        Cache::forget(self::QUIZZES_PUBLIC_KEY);
        Cache::forget(self::QUIZZES_PUBLIC_KEY . ':all');

        if ($slug) {
            Cache::forget(self::quizDetailKey($slug));
        }
    }
}
