<?php

namespace App\Http\Controllers\Web;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __construct(
        private readonly SiteSettingService $settingService,
        private readonly PublicContentCacheService $cacheService,
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function index(Request $request): View
    {
        $categories = Cache::remember(
            PublicContentCacheService::CATEGORIES_KEY,
            3600,
            fn () => Category::query()->orderBy('sort_order')->get(),
        );

        $ttl = $this->cacheService->resolveScheduleAwareTtl(3600);
        $dailyJokes = Cache::remember(
            PublicContentCacheService::DAILY_JOKES_KEY,
            $ttl,
            fn (): array => [
                'featured' => StaticJoke::query()
                    ->with('category')
                    ->published()
                    ->dailyFeatured()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('published_at')
                    ->limit(3)
                    ->get(),
                'favorites' => StaticJoke::query()
                    ->with('category')
                    ->published()
                    ->where('access_level', AccessLevel::Public)
                    ->orderByDesc('likes_count')
                    ->orderByDesc('published_at')
                    ->limit(6)
                    ->get(),
            ],
        );

        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        return view('pages.home', [
            'categories' => $categories,
            'dailyJokes' => $dailyJokes['featured'],
            'favoriteJokes' => $dailyJokes['favorites'],
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }

    public function faq(Request $request): View
    {
        $faqItems = json_decode((string) $this->settingService->get('faq_content', '[]'), true) ?: [];
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $activeToken = $this->tokenSessionService->resolveActiveToken($request);

        return view('pages.faq', [
            'faqItems' => $faqItems,
            'packageInfo' => $packageInfo,
            'activeToken' => $activeToken,
        ]);
    }
}
