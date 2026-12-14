<?php

namespace App\Http\Controllers\Web;

use App\Filament\Pages\HomepageSettingsPage;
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
        $categoryJokesFeed = $this->cacheService->getCategoryJokesFeed(4);
        $dailyJokes = $this->cacheService->getDailyAndFavoriteJokes();
        $quizzes = $this->cacheService->getPublishedQuizzes(publicOnly: false);

        $activeToken = $this->tokenSessionService->resolveActiveToken($request);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $heroImagePath = $this->settingService->get('hero_image_path');
        $heroImageUrl = (filled($heroImagePath) && Storage::disk('public')->exists($heroImagePath))
            ? Storage::disk('public')->url($heroImagePath)
            : asset('images/hero-ketawa.jpg');

        $rawImgOpacity = $this->settingService->get('hero_image_opacity', '35');
        $imgOpacityPercent = is_numeric($rawImgOpacity) ? max(0, min(100, (int) $rawImgOpacity)) : 35;

        $rawOverlayOpacity = $this->settingService->get('hero_overlay_opacity', '75');
        $overlayPercent = is_numeric($rawOverlayOpacity) ? max(0, min(95, (int) $rawOverlayOpacity)) : 75;

        return view('pages.home', [
            'categories' => $categories,
            'categoryJokesFeed' => $categoryJokesFeed,
            'dailyJokes' => $dailyJokes['featured'],
            'favoriteJokes' => $dailyJokes['favorites'],
            'quizzes' => $quizzes,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
            'heroConfig' => [
                'image_url' => $heroImageUrl,
                'image_opacity' => number_format($imgOpacityPercent / 100, 2, '.', ''),
                'overlay_start' => number_format($overlayPercent / 100, 2, '.', ''),
                'overlay_mid' => number_format(max(0, ($overlayPercent - 10) / 100), 2, '.', ''),
                'overlay_end' => number_format(min(0.98, ($overlayPercent + 8) / 100), 2, '.', ''),
                'title' => $this->settingService->get('hero_title') ?: HomepageSettingsPage::DEFAULT_HERO_TITLE,
                'subtitle' => $this->settingService->get('hero_subtitle') ?: HomepageSettingsPage::DEFAULT_HERO_SUBTITLE,
                'placeholder' => $this->settingService->get('hero_prompt_placeholder') ?: HomepageSettingsPage::DEFAULT_HERO_PLACEHOLDER,
            ],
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
