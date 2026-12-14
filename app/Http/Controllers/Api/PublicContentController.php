<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Content\PublicContentCacheService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicContentController extends Controller
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
        private readonly TokenSessionService $tokenSessionService,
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

    public function quiz(string $slug, Request $request): JsonResponse
    {
        $quiz = $this->cacheService->getQuizDetailBySlug($slug);
        if (! $quiz) {
            return response()->json([
                'message' => 'Kuis tidak ditemukan.',
            ], 404);
        }

        if (($quiz['is_token_active'] ?? false) && $this->tokenSessionService->resolveActiveToken($request) === null) {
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
                'description' => $quiz['description'],
                'quiz_type' => $quiz['quiz_type'],
                'access_level' => $quiz['access_level'],
                'results_json' => $quiz['results_json'],
                'questions' => $quiz['questions'],
            ],
        ]);
    }
}
