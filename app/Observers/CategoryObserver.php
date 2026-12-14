<?php

namespace App\Observers;

use App\Models\Category;
use App\Services\Content\PublicContentCacheService;
use Illuminate\Support\Facades\Storage;

class CategoryObserver
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function saved(Category $category): void
    {
        if ($category->wasChanged('image_path')) {
            $oldPath = $category->getOriginal('image_path');
            if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $category->image_path && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        $this->cacheService->invalidateCategories();
    }

    public function deleted(Category $category): void
    {
        if (is_string($category->image_path) && $category->image_path !== '' && Storage::disk('public')->exists($category->image_path)) {
            Storage::disk('public')->delete($category->image_path);
        }

        $this->cacheService->invalidateCategories();
    }
}
