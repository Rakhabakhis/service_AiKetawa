<?php

namespace App\Http\Controllers\Web;

use App\Enums\AccessLevel;
use App\Http\Controllers\Controller;
use App\Models\StaticJoke;
use App\Services\Content\JokeLikeService;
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
}
