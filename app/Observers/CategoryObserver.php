<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\Content\PublicContentCacheService;

class CategoryObserver
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function saved(Category $category): void
    {
        $this->cacheService->invalidateCategories();
    }

    public function deleted(Category $category): void
    {
        $this->cacheService->invalidateCategories();
    }
}
