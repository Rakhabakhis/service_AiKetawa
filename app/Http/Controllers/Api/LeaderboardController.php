<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Content\PublicContentCacheService;
use App\Services\Content\SiteSettingService;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Quiz\QuizSubmissionService;
use App\Services\Token\TokenService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    public function __construct(
        private readonly LeaderboardService $leaderboardService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly TokenService $tokenService,
        private readonly PublicContentCacheService $cacheService,
        private readonly SiteSettingService $settingService,
        private readonly QuizSubmissionService $quizSubmissionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $limit = $request->filled('limit') ? max(1, min(50, $request->integer('limit'))) : null;
        $period = $this->leaderboardService->currentPeriodKey();

        $viewerToken = null;
        $code = $this->tokenSessionService->getCodeFromRequest($request);
        if ($code !== null) {
            $viewerToken = $this->tokenService->findAndSyncExpiration($code);
        }

        $viewerHash = $viewerToken?->subscriber_hash;

        return response()->json([
            'enabled' => $this->leaderboardService->isEnabled(),
            'period_key' => $period,
            'total_participants' => $this->leaderboardService->getTotalParticipants($period),
            'entries' => $this->leaderboardService->getTopLeaderboard(
                limit: $limit,
                periodKey: $period,
                viewerSubscriberHash: $viewerHash,
            ),
            'my_rank' => $this->leaderboardService->getSubscriberSummary($viewerHash, $period),
        ]);
    }

    public function updateNickname(Request $request): JsonResponse
    {
        $code = $this->tokenSessionService->getCodeFromRequest($request);
        if ($code === null) {
            return response()->json([
                'message' => 'Masukkan kode token aktif untuk mengatur nama panggilan.',
                'code' => 'token_required',
            ], 401);
        }

        $token = $this->tokenService->findAndSyncExpiration($code);
        if (! $token || ! filled($token->subscriber_hash)) {
            return response()->json([
                'message' => 'Token ini belum terhubung ke profil subscriber.',
                'code' => 'no_subscriber_identity',
            ], 422);
        }

        $nickname = (string) $request->input('display_name', '');
        $res = $this->leaderboardService->updateDisplayName((string) $token->subscriber_hash, $nickname);

        if (! $res['ok']) {
            return response()->json([
                'message' => $res['message'],
                'code' => 'invalid_nickname',
            ], 422);
        }

        $period = $this->leaderboardService->currentPeriodKey();

        return response()->json([
            'ok' => true,
            'message' => $res['message'],
            'display_name' => $res['display_name'],
            'leaderboard_summary' => $this->leaderboardService->getSubscriberSummary($token->subscriber_hash, $period),
            'entries' => $this->leaderboardService->getTopLeaderboard(
                periodKey: $period,
                viewerSubscriberHash: $token->subscriber_hash,
            ),
        ]);
    }

    public function submitQuiz(string $slug, Request $request): JsonResponse
    {
        $quiz = $this->cacheService->getQuizDetailBySlug($slug);
        if (! $quiz) {
            return response()->json(['message' => 'Kuis tidak ditemukan.'], 404);
        }

        $token = $this->tokenSessionService->resolveNonExpiredToken($request);
        $requiresToken = $this->settingService->isQuizTokenRequired() || (bool) ($quiz['is_token_active'] ?? false);
        if ($requiresToken && $token === null) {
            return response()->json([
                'message' => 'Kuis ini khusus untuk pemilik token aktif.',
                'code' => 'token_required',
            ], 401);
        }

        $answers = $request->input('answers', []);
        if (! is_array($answers)) {
            return response()->json([
                'message' => 'Format jawaban kuis tidak valid.',
                'code' => 'invalid_answers',
            ], 422);
        }

        $result = $this->quizSubmissionService->submit($quiz, $answers, $token);

        return response()->json($result);
    }

    public function completeQuiz(string $slug, Request $request): JsonResponse
    {
        $quiz = $this->cacheService->getQuizDetailBySlug($slug);
        if (! $quiz) {
            return response()->json(['message' => 'Kuis tidak ditemukan.'], 404);
        }

        $token = $this->tokenSessionService->resolveNonExpiredToken($request);
        $requiresToken = $this->settingService->isQuizTokenRequired() || (bool) ($quiz['is_token_active'] ?? false);
        if ($requiresToken && $token === null) {
            return response()->json([
                'message' => 'Kuis ini khusus untuk pemilik token aktif.',
                'code' => 'token_required',
            ], 401);
        }

        $answers = $request->input('answers');
        $hasQuestions = ! empty($quiz['questions']);

        if ($hasQuestions && ! is_array($answers)) {
            return response()->json([
                'message' => 'Kirimkan jawaban kuis untuk dinilai oleh server.',
                'code' => 'answers_required',
            ], 422);
        }

        if ($hasQuestions && is_array($answers)) {
            $submitted = $this->quizSubmissionService->submit($quiz, $answers, $token);

            return response()->json([
                'ok' => true,
                'awarded' => $submitted['awarded'],
                'points' => $submitted['points_awarded'],
                'reason' => $submitted['reason'],
                'leaderboard_summary' => $submitted['leaderboard_summary'],
            ]);
        }

        $result = $this->leaderboardService->recordQuizCompletion($token, $slug);

        return response()->json([
            'ok' => true,
            'awarded' => $result['awarded'],
            'points' => $result['points'],
            'reason' => $result['reason'],
            'leaderboard_summary' => $token && filled($token->subscriber_hash)
                ? $this->leaderboardService->getSubscriberSummary($token->subscriber_hash)
                : null,
        ]);
    }
}
