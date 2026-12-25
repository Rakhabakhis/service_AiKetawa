<?php

namespace App\Http\Controllers\Web;

use App\Enums\QuizType;
use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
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

    public function index(Request $request): View
    {
        $activeToken = $this->tokenSessionService->resolveNonExpiredToken($request);
        $quizzes = $this->cacheService->getPublishedQuizzes(publicOnly: false);
        $packageInfo = json_decode((string) $this->settingService->get('package_info', '{}'), true) ?: [];
        $quizRequiresToken = $this->settingService->isQuizTokenRequired();

        $attemptsByQuizId = ($activeToken && filled($activeToken->subscriber_hash))
            ? QuizAttempt::query()
                ->where('subscriber_hash', $activeToken->subscriber_hash)
                ->get(['quiz_id', 'correct_count', 'total_questions', 'points_awarded', 'completed_at'])
                ->keyBy('quiz_id')
            : collect();

        $mappedQuizzes = array_map(static function (array $quiz) use ($attemptsByQuizId, $quizRequiresToken, $activeToken): array {
            /** @var QuizAttempt|null $attempt */
            $attempt = $attemptsByQuizId->get($quiz['id']);
            $needsToken = $quizRequiresToken || ! ($quiz['is_public'] ?? false);

            return [
                ...$quiz,
                'is_locked' => $needsToken && $activeToken === null,
                'max_points' => max(1, (int) ($quiz['questions_count'] ?? 0)) * max(1, (int) ($quiz['points_per_correct'] ?? 1)),
                'attempt' => $attempt ? [
                    'correct_count' => $attempt->correct_count,
                    'total_questions' => $attempt->total_questions,
                    'points_awarded' => $attempt->points_awarded,
                    'completed_at' => $attempt->completed_at?->toIso8601String(),
                ] : null,
            ];
        }, $quizzes);

        $completedCount = count(array_filter($mappedQuizzes, static fn (array $q): bool => $q['attempt'] !== null));
        $remainingPoints = array_sum(array_map(
            static fn (array $q): int => $q['attempt'] === null ? (int) $q['max_points'] : 0,
            $mappedQuizzes,
        ));

        if ($activeToken && count($mappedQuizzes) > 1) {
            usort($mappedQuizzes, static function (array $a, array $b): int {
                $aDone = $a['attempt'] !== null ? 1 : 0;
                $bDone = $b['attempt'] !== null ? 1 : 0;

                return $aDone <=> $bDone;
            });
        }

        $themes = array_values(array_unique(array_filter(array_map(
            static fn (array $q): string => trim((string) ($q['theme'] ?: $q['quiz_type_label'])),
            $mappedQuizzes,
        ))));

        return view('pages.quizzes-index', [
            'quizzes' => $mappedQuizzes,
            'themes' => $themes,
            'completedCount' => $completedCount,
            'remainingPoints' => $remainingPoints,
            'totalQuizzes' => count($mappedQuizzes),
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }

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

        $previousAttempt = (! $isLocked && $activeToken && filled($activeToken->subscriber_hash))
            ? QuizAttempt::query()
                ->where('quiz_id', $quiz['id'])
                ->where('subscriber_hash', $activeToken->subscriber_hash)
                ->first(['correct_count', 'total_questions', 'points_awarded', 'completed_at'])
            : null;

        $quizData = $isLocked ? null : [
            'slug' => $quiz['slug'],
            'title' => $quiz['title'],
            'theme' => $quiz['theme'] ?? null,
            'quiz_type' => $quiz['quiz_type'],
            'points_per_correct' => max(1, (int) ($quiz['points_per_correct'] ?? 1)),
            'is_personality' => $quiz['quiz_type'] === QuizType::Personality->value,
            'results_json' => $quiz['results_json'] ?? [],
            'previous_attempt' => $previousAttempt ? [
                'correct_count' => $previousAttempt->correct_count,
                'total_questions' => $previousAttempt->total_questions,
                'points_awarded' => $previousAttempt->points_awarded,
            ] : null,
            'questions' => PublicContentCacheService::stripAnswerKeys($quiz['questions'] ?? []),
        ];

        return view('pages.quiz-play', [
            'quiz' => $quiz,
            'quizData' => $quizData,
            'isLocked' => $isLocked,
            'previousAttempt' => $previousAttempt,
            'shareMeta' => $shareMeta,
            'activeToken' => $activeToken,
            'packageInfo' => $packageInfo,
        ]);
    }
}
