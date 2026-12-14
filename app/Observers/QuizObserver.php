<?php

namespace App\Observers;

use App\Models\Quiz;
use App\Services\Content\PublicContentCacheService;

class QuizObserver
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    public function saved(Quiz $quiz): void
    {
        $this->cacheService->invalidateQuiz($quiz->slug);

        if ($quiz->wasChanged('slug') && $quiz->getOriginal('slug')) {
            $this->cacheService->invalidateQuiz((string) $quiz->getOriginal('slug'));
        }
    }

    public function deleted(Quiz $quiz): void
    {
        $this->cacheService->invalidateQuiz($quiz->slug);
    }
}
