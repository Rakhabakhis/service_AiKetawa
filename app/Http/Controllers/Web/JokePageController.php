<?php

namespace App\Http\Controllers\Web;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\JokeLikeService;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\PublicJokeQuotaService;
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
        private readonly PublicJokeQuotaService $publicJokeQuotaService,
    ) {}

    public function index(Request $request): View
    {
        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
        $categories = $this->cacheService->getCategories();
        $categoryJokesFeed = $this->cacheService->getCategoryJokesFeed(1);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        $publicCategoryQuota = $activeToken === null
            ? $this->publicJokeQuotaService->categoryStatus($request)
            : null;
        $unlockedCategoryIds = is_array($publicCategoryQuota['unlocked_ids'] ?? null)
            ? array_map('intval', $publicCategoryQuota['unlocked_ids'])
            : [];
        $categoryRemaining = (int) ($publicCategoryQuota['remaining'] ?? 0);

        $mappedCategories = array_map(function (array $cat) use ($categoryJokesFeed, $activeToken, $unlockedCategoryIds, $categoryRemaining): array {
            $catId = (int) ($cat['id'] ?? 0);
            $bucket = $categoryJokesFeed[$catId] ?? ['total' => 0, 'total_likes' => 0, 'jokes' => []];
            $firstJoke = $bucket['jokes'][0]['content'] ?? null;
            $isUnlocked = $activeToken !== null || in_array($catId, $unlockedCategoryIds, true);
            $isQuotaBlocked = $activeToken === null && ! $isUnlocked && $categoryRemaining <= 0;

            return [
                'id' => $catId,
                'name' => (string) ($cat['name'] ?? ''),
                'slug' => (string) ($cat['slug'] ?? ''),
                'image_path' => $cat['image_path'] ?? null,
                'total' => (int) ($bucket['total'] ?? 0),
                'total_likes' => (int) ($bucket['total_likes'] ?? 0),
                'sample_preview' => is_string($firstJoke) && $firstJoke !== ''
                    ? \Illuminate\Support\Str::limit($firstJoke, 72, '...')
                    : null,
                'is_unlocked' => $isUnlocked,
                'is_quota_blocked' => $isQuotaBlocked,
                'url' => route('jokes.category', ['slug' => $cat['slug']]),
            ];
        }, $categories);

        return view('pages.jokes-index', [
            'categories' => $mappedCategories,
            'activeToken' => $activeToken,
            'publicCategoryQuota' => $publicCategoryQuota,
            'publicJokeQuota' => $activeToken ? null : $this->publicJokeQuotaService->status($request),
            'packageInfo' => $packageInfo,
        ]);
    }

    public function show(string $slug, Request $request): View
    {
        $joke = StaticJoke::query()
            ->with('category')
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
        $isLocked = $joke->access_level === AccessLevel::TokenActive && $activeToken === null;
        $publicLimitReached = false;
        $publicQuota = null;

        if (! $isLocked && $activeToken === null) {
            $publicQuota = $this->publicJokeQuotaService->attemptAccess($request, $joke->id);
            if (! $publicQuota['allowed']) {
                $isLocked = true;
                $publicLimitReached = true;
            }
        }

        $shareMeta = $this->shareMetaService->forStaticJoke($joke);
        if ($isLocked) {
            $shareMeta['description'] = $publicLimitReached
                ? 'Batas baca gratis publik telah tercapai. Aktifkan paket atau masukkan kode token untuk membaca selengkapnya.'
                : 'Konten eksklusif AI Ketawa × Telkomsel. Masukkan kode token aktif untuk membaca jokes ini.';
        }

        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $displayLikes = $joke->likes_count + $this->likeService->getBufferedCount($joke->id);

        return view('pages.joke-detail', [
            'joke' => $joke,
            'displayLikes' => $displayLikes,
            'isLocked' => $isLocked,
            'publicLimitReached' => $publicLimitReached,
            'publicJokeQuota' => $publicQuota,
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
        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
        $categories = $this->cacheService->getCategories();
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        $categoryLocked = false;
        $publicCategoryQuota = null;
        if ($activeToken === null) {
            $publicCategoryQuota = $this->publicJokeQuotaService->attemptCategoryAccess($request, $category->id);
            if (! $publicCategoryQuota['allowed']) {
                $categoryLocked = true;
            }
        }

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
            'categoryLocked' => $categoryLocked,
            'publicCategoryQuota' => $publicCategoryQuota,
            'publicJokeQuota' => $activeToken ? null : $this->publicJokeQuotaService->status($request),
            'packageInfo' => $packageInfo,
        ]);
    }

    public function favorites(Request $request): View
    {
        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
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
            'publicJokeQuota' => $activeToken ? null : $this->publicJokeQuotaService->status($request),
            'packageInfo' => $packageInfo,
        ]);
    }
}
