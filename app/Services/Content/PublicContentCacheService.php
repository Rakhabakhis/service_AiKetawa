<?php

namespace App\Services\Content;

use App\Enums\AccessLevel;
use App\Models\Category;
use App\Models\Quiz;
use App\Models\StaticJoke;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Centralized public content cache keys, schedule-aware TTLs, and invalidation.
 * Stores only plain arrays in Redis to stay compliant with Laravel 13's serializable_classes=false hardening.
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

    /**
     * @return array<int, array{id: int, name: string, slug: string, image_path: ?string}>
     */
    public function getCategories(): array
    {
        return Cache::remember(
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

        return Cache::remember(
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
                    'description' => $quiz->description,
                    'quiz_type' => $quiz->quiz_type->value,
                    'quiz_type_label' => $quiz->quiz_type->label(),
                    'access_level' => $quiz->access_level->value,
                    'is_public' => $quiz->access_level === AccessLevel::Public,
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
                    'description' => $quiz->description,
                    'quiz_type' => $quiz->quiz_type->value,
                    'quiz_type_label' => $quiz->quiz_type->label(),
                    'access_level' => $quiz->access_level->value,
                    'is_token_active' => $quiz->access_level === AccessLevel::TokenActive,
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
        Cache::forget(self::QUIZZES_PUBLIC_KEY . ':all');

        if ($slug) {
            Cache::forget(self::quizDetailKey($slug));
        }
    }
}
