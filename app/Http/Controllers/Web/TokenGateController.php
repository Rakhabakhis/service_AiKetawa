<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TokenGateController extends Controller
{
    public function __construct(
        private readonly SiteSettingService $settingService,
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (! $this->settingService->isFullTokenGated() || $this->tokenSessionService->resolveNonExpiredToken($request) !== null) {
            return redirect()->route('home');
        }

        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        return view('pages.token-gate', [
            'packageInfo' => $packageInfo,
            'activeToken' => null,
        ]);
    }
}
