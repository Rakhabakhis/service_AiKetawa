<?php

namespace App\Observers;

use App\Models\StaticJoke;
use App\Services\Content\PublicContentCacheService;

class StaticJokeObserver
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function saved(StaticJoke $staticJoke): void
    {
        $this->cacheService->invalidateJokes();
    }

    public function deleted(StaticJoke $staticJoke): void
    {
        $this->cacheService->invalidateJokes();
    }
}
