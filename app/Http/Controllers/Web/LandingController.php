<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
        $categories = $this->cacheService->getCategories();
        $dailyJokes = $this->cacheService->getDailyAndFavoriteJokes();
        $quizzes = $this->cacheService->getPublishedQuizzes(publicOnly: false);

        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $heroImagePath = $this->settingService->get('hero_image_path');
        $heroImageUrl = filled($heroImagePath)
            ? Storage::disk('public')->url($heroImagePath)
            : asset('images/hero-ketawa.jpg');

        return view('pages.home', [
            'categories' => $categories,
            'dailyJokes' => $dailyJokes['featured'],
            'favoriteJokes' => $dailyJokes['favorites'],
            'quizzes' => $quizzes,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
            'heroImageUrl' => $heroImageUrl,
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
