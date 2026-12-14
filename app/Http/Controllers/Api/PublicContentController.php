<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PublicContentController extends Controller
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function index(): JsonResponse
    {
        $categories = Cache::remember(
            PublicContentCacheService::CATEGORIES_KEY,
            3600,
            fn (): array => Category::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'slug', 'image_path'])
                ->toArray(),
        );

        $ttl = $this->cacheService->resolveScheduleAwareTtl(3600);

        $dailyJokes = Cache::remember(
            PublicContentCacheService::DAILY_JOKES_KEY,
            $ttl,
            fn (): array => [
                'featured' => StaticJoke::query()
                    ->with('category:id,name,slug')
                    ->published()
                    ->dailyFeatured()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('published_at')
                    ->limit(3)
                    ->get(['id', 'category_id', 'slug', 'content', 'likes_count', 'published_at'])
                    ->toArray(),
                'favorites' => StaticJoke::query()
                    ->with('category:id,name,slug')
                    ->published()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('likes_count')
                    ->orderByDesc('published_at')
                    ->limit(6)
                    ->get(['id', 'category_id', 'slug', 'content', 'likes_count', 'published_at'])
                    ->toArray(),
            ],
        );

        return response()->json([
            'categories' => $categories,
            'daily_jokes' => $dailyJokes['featured'],
            'favorite_jokes' => $dailyJokes['favorites'],
        ]);
    }
}
