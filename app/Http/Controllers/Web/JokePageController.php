<?php

namespace App\Http\Controllers\Web;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\JokeLikeService;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\ShareMetaService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JokePageController extends Controller
{
    public function __construct(
        private readonly ShareMetaService $shareMetaService,
        private readonly JokeLikeService $likeService,
        private readonly SiteSettingService $settingService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function show(string $slug, Request $request): View
    {
        $joke = StaticJoke::query()
            ->with('category')
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $isLocked = $joke->access_level === AccessLevel::TokenActive && $activeToken === null;

        $shareMeta = $this->shareMetaService->forStaticJoke($joke);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $displayLikes = $joke->likes_count + $this->likeService->getBufferedCount($joke->id);

        return view('pages.joke-detail', [
            'joke' => $joke,
            'displayLikes' => $displayLikes,
            'isLocked' => $isLocked,
            'shareMeta' => $shareMeta,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }

    public function category(string $slug, Request $request): View
    {
        $category = Category::query()
            ->where('slug', $slug)
            ->firstOrFail(['id', 'name', 'slug', 'image_path']);

        $sort = $request->query('sort') === 'popular' ? 'popular' : 'latest';
        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $categories = $this->cacheService->getCategories();
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        $query = StaticJoke::query()
            ->published()
            ->where('category_id', $category->id);

        if ($sort === 'popular') {
            $query->orderByDesc('likes_count')
                ->orderByDesc('published_at')
                ->orderByDesc('id');
        } else {
            $query->orderByDesc('published_at')
                ->orderByDesc('id');
        }

        $jokes = $query->simplePaginate(12, [
            'id',
            'category_id',
            'slug',
            'content',
            'access_level',
            'is_daily_featured',
            'likes_count',
            'published_at',
        ]);

        if ($sort === 'popular') {
            $jokes->appends(['sort' => 'popular']);
        }

        $jokeIds = $jokes->getCollection()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $bufferedLikes = $this->likeService->getBufferedCounts($jokeIds);

        return view('pages.category-jokes', [
            'category' => $category,
            'categories' => $categories,
            'jokes' => $jokes,
            'sort' => $sort,
            'bufferedLikes' => $bufferedLikes,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }

    public function favorites(Request $request): View
    {
        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $categories = $this->cacheService->getCategories();
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        $jokes = StaticJoke::query()
            ->with('category:id,name,slug')
            ->published()
            ->orderByDesc('likes_count')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(12, [
                'id',
                'category_id',
                'slug',
                'content',
                'access_level',
                'is_daily_featured',
                'likes_count',
                'published_at',
            ]);

        $jokeIds = $jokes->getCollection()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $bufferedLikes = $this->likeService->getBufferedCounts($jokeIds);

        return view('pages.favorite-jokes', [
            'categories' => $categories,
            'jokes' => $jokes,
            'bufferedLikes' => $bufferedLikes,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }
}
