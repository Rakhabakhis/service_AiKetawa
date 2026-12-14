<?php

namespace App\Observers;

use App\Models\SiteSetting;
use App\Services\Content\SiteSettingService;

class SiteSettingObserver
{
    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    public function saved(SiteSetting $siteSetting): void
    {
        $this->settingService->invalidate();
    }

    public function deleted(SiteSetting $siteSetting): void
    {
        $this->settingService->invalidate();
    }
}
