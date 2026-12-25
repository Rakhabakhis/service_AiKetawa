<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\PublicJokeQuotaService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicContentController extends Controller
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly SiteSettingService $settingService,
        private readonly PublicJokeQuotaService $publicJokeQuotaService,
    ) {}

    public function index(): JsonResponse
    {
        $categories = $this->cacheService->getCategories();
        $dailyJokes = $this->cacheService->getDailyAndFavoriteJokes();
        $quizzes = $this->cacheService->getPublishedQuizzes(publicOnly: true);

        return response()->json([
            'categories' => $categories,
            'daily_jokes' => $dailyJokes['featured'],
            'favorite_jokes' => $dailyJokes['favorites'],
            'quizzes' => array_map(static fn (array $q): array => [
                'id' => $q['id'],
                'slug' => $q['slug'],
                'title' => $q['title'],
                'description' => $q['description'],
                'quiz_type' => $q['quiz_type'],
                'access_level' => $q['access_level'],
                'questions_count' => $q['questions_count'],
            ], $quizzes),
        ]);
    }

    public function unlockPublicJoke(int $id, Request $request): JsonResponse
    {
        $joke = StaticJoke::query()
            ->published()
            ->find($id, ['id', 'slug', 'content', 'access_level']);

        if (! $joke) {
            return response()->json(['message' => 'Jokes tidak ditemukan.'], 404);
        }

        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);

        if ($activeToken === null) {
            if ($joke->access_level === AccessLevel::TokenActive) {
                return response()->json([
                    'message' => 'Jokes ini khusus pemilik token aktif.',
                    'code' => 'token_required',
                ], 403);
            }

            $attempt = $this->publicJokeQuotaService->attemptAccess($request, $joke->id);
            if (! $attempt['allowed']) {
                return response()->json([
                    'message' => "Batas baca gratis publik ({$attempt['limit']}x) sudah tercapai. Aktifkan paket atau masukkan token untuk baca sepuasnya!",
                    'code' => 'public_joke_limit_reached',
                    'quota' => $attempt,
                ], 403);
            }
        } else {
            $attempt = null;
        }

        $detailUrl = route('jokes.show', ['slug' => $joke->slug]);

        return response()->json([
            'allowed' => true,
            'joke' => [
                'id' => $joke->id,
                'slug' => $joke->slug,
                'content' => $joke->content,
                'detail_url' => $detailUrl,
                'share_url' => 'https://wa.me/?text=' . urlencode($joke->content . "\n\nBaca jokes lainnya di AI Ketawa: " . $detailUrl),
            ],
            'quota' => $attempt,
        ]);
    }

    public function unlockPublicCategory(string $slug, Request $request): JsonResponse
    {
        $category = Category::query()
            ->where('slug', strtolower(trim($slug)))
            ->first(['id', 'name', 'slug']);

        if (! $category) {
            return response()->json(['message' => 'Kategori tidak ditemukan.'], 404);
        }

        $token = $this->tokenSessionService->resolveNonExpiredToken($request);
        $catAttempt = null;
        $unlockedJokeIds = [];

        if ($token === null) {
            $catAttempt = $this->publicJokeQuotaService->attemptCategoryAccess($request, $category->id);
            if (! $catAttempt['allowed']) {
                return response()->json([
                    'message' => "Akses kategori gratis dibatasi maksimal {$catAttempt['limit']} kategori. Aktifkan paket atau masukkan token untuk membuka semua kategori!",
                    'code' => 'public_category_limit_reached',
                    'category_quota' => $catAttempt,
                ], 403);
            }

            $unlockedJokeIds = $this->publicJokeQuotaService->status($request)['unlocked_ids'];
        }

        $feed = $this->cacheService->getCategoryJokesFeed(4);
        $bucket = $feed[$category->id] ?? ['total' => 0, 'total_likes' => 0, 'jokes' => []];
        $hasSession = $token !== null;

        $mappedJokes = array_map(static function (array $item) use ($hasSession, $unlockedJokeIds): array {
            $jokeId = (int) $item['id'];
            $detailUrl = route('jokes.show', ['slug' => $item['slug']]);
            $isUnlocked = $hasSession || in_array($jokeId, $unlockedJokeIds, true);
            $fullContent = (string) $item['content'];

            return [
                'id' => $jokeId,
                'slug' => (string) $item['slug'],
                'locked' => ! $isUnlocked,
                'preview' => Str::limit($fullContent, 78, '...'),
                'content' => $isUnlocked ? $fullContent : '',
                'likes_count' => (int) ($item['likes_count'] ?? 0),
                'liked' => false,
                'detail_url' => $detailUrl,
                'share_url' => $isUnlocked
                    ? ('https://wa.me/?text=' . urlencode($fullContent . "\n\nBaca jokes lainnya di AI Ketawa: " . $detailUrl))
                    : '',
            ];
        }, is_array($bucket['jokes'] ?? null) ? $bucket['jokes'] : []);

        return response()->json([
            'allowed' => true,
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'total' => (int) ($bucket['total'] ?? count($mappedJokes)),
                'total_likes' => (int) ($bucket['total_likes'] ?? 0),
                'url' => route('jokes.category', ['slug' => $category->slug]),
                'locked' => false,
                'jokes' => $mappedJokes,
            ],
            'category_quota' => $catAttempt,
        ]);
    }

    public function quiz(string $slug, Request $request): JsonResponse
    {
        $quiz = $this->cacheService->getQuizDetailBySlug($slug);
        if (! $quiz) {
            return response()->json([
                'message' => 'Kuis tidak ditemukan.',
            ], 404);
        }

        $requiresToken = $this->settingService->isQuizTokenRequired() || (bool) ($quiz['is_token_active'] ?? false);
        if ($requiresToken && $this->tokenSessionService->resolveNonExpiredToken($request) === null) {
            return response()->json([
                'message' => 'Kuis ini khusus untuk pemilik token aktif (tidak memotong kuota AI).',
                'code' => 'token_required',
            ], 401);
        }

        return response()->json([
            'quiz' => [
                'id' => $quiz['id'],
                'slug' => $quiz['slug'],
                'title' => $quiz['title'],
                'theme' => $quiz['theme'] ?? null,
                'description' => $quiz['description'],
                'quiz_type' => $quiz['quiz_type'],
                'points_per_correct' => $quiz['points_per_correct'] ?? 1,
                'access_level' => $quiz['access_level'],
                'results_json' => $quiz['results_json'],
                'questions' => PublicContentCacheService::stripAnswerKeys($quiz['questions'] ?? []),
            ],
        ]);
    }
}
