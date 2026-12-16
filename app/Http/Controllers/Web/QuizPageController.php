<?php

namespace App\Http\Controllers\Web;

use App\Enums\QuizType;
use App\Http\Controllers\Controller;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\ShareMetaService;
use App\Services\Content\SiteSettingService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuizPageController extends Controller
{
    public function __construct(
        private readonly PublicContentCacheService $cacheService,
        private readonly ShareMetaService $shareMetaService,
        private readonly SiteSettingService $settingService,
        private readonly TokenSessionService $tokenSessionService,
    ) {}

    public function play(string $slug, Request $request): View
    {
        $quiz = $this->cacheService->getQuizDetailBySlug($slug);
        abort_if($quiz === null, 404);

        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
        $requiresToken = $this->settingService->isQuizTokenRequired() || (bool) ($quiz['is_token_active'] ?? false);
        $isLocked = $requiresToken && $activeToken === null;

        $resultKey = is_string($request->query('hasil')) ? $request->query('hasil') : null;
        $shareMeta = $this->shareMetaService->forQuiz($quiz, $resultKey);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];

        $quizData = $isLocked ? null : [
            'slug' => $quiz['slug'],
            'title' => $quiz['title'],
            'quiz_type' => $quiz['quiz_type'],
            'is_personality' => $quiz['quiz_type'] === QuizType::Personality->value,
            'results_json' => $quiz['results_json'] ?? [],
            'questions' => array_map(static fn (array $q): array => [
                'id' => $q['id'],
                'question_text' => $q['question_text'],
                'options_json' => $q['options_json'] ?? [],
            ], $quiz['questions'] ?? []),
        ];

        return view('pages.quiz-play', [
            'quiz' => $quiz,
            'quizData' => $quizData,
            'isLocked' => $isLocked,
            'shareMeta' => $shareMeta,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }
}
