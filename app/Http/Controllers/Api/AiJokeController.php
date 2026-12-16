<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TokenUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenerateJokeRequest;
use App\Jobs\RecordTokenLogJob;
use App\Services\Ai\AiGenerationHistoryService;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\ContentGuardrailService;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Token\TokenService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AiJokeController extends Controller
{
    public function __construct(
        private readonly TokenService $tokenService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly ContentGuardrailService $guardrailService,
        private readonly AiProviderManager $aiProviderManager,
        private readonly AiGenerationHistoryService $historyService,
        private readonly LeaderboardService $leaderboardService,
    ) {}

    public function history(Request $request): JsonResponse
    {
        $code = $this->tokenSessionService->getCodeFromRequest($request);
        if ($code === null) {
            return response()->json([
                'authenticated' => false,
                'history' => [],
            ], 401);
        }

        $token = $this->tokenService->findAndSyncExpiration($code);
        if (! $token) {
            return response()->json([
                'authenticated' => false,
                'history' => [],
            ], 401);
        }

        return response()->json([
            'authenticated' => true,
            'history' => $this->historyService->list($token),
        ]);
    }

    public function generate(GenerateJokeRequest $request): JsonResponse
    {
        $code = $this->tokenSessionService->getCodeFromRequest($request);
        if ($code === null) {
            return response()->json([
                'message' => 'Masukkan kode token aktif terlebih dahulu untuk menggunakan Tanya AI.',
                'code' => 'token_required',
            ], 401);
        }

        $prompt = trim($request->string('prompt')->toString());
        $category = $request->filled('category') ? trim($request->string('category')->toString()) : null;

        if (! $this->guardrailService->passesPreFilter($prompt)) {
            return response()->json([
                'message' => 'Topik tersebut tidak diizinkan oleh filter keamanan kami. Tenang, kuota Anda tidak terpotong.',
                'code' => 'blocked_input',
            ], 422);
        }

        $ip = $request->ip();

        try {
            return $this->tokenService->withTokenLock($code, function () use ($code, $prompt, $category, $ip): JsonResponse {
                $token = $this->tokenService->reserveQuota($code);

                try {
                    $result = $this->aiProviderManager->generateJoke($prompt, $category);
                } catch (Throwable $e) {
                    $this->tokenService->refundQuota($token->id);

                    RecordTokenLogJob::dispatch(
                        tokenId: $token->id,
                        promptTopic: $prompt,
                        category: $category,
                        ipAddress: $ip,
                        aiProvider: 'unknown',
                        isFallback: false,
                        aiStatus: 'failed',
                        errorCode: 'unexpected_exception',
                        responseTimeMs: 0,
                    );

                    return response()->json([
                        'message' => 'Waduh, mesin komedi AI lagi ngadat sebentar. Tenang, kuota token Anda tidak terpotong!',
                        'code' => 'ai_unavailable',
                    ], 503);
                }

                if (! $result->success || $result->content === null) {
                    $this->tokenService->refundQuota($token->id);

                    RecordTokenLogJob::dispatch(
                        tokenId: $token->id,
                        promptTopic: $prompt,
                        category: $category,
                        ipAddress: $ip,
                        aiProvider: $result->provider,
                        isFallback: $result->isFallback,
                        aiStatus: 'failed',
                        errorCode: $result->errorCode,
                        responseTimeMs: $result->latencyMs,
                    );

                    return response()->json([
                        'message' => 'Waduh, AI lagi ngopi sebentar dan gagal merespons. Tenang, kuota token Anda tidak terpotong!',
                        'code' => 'ai_unavailable',
                    ], 503);
                }

                if (! $this->guardrailService->passesPostFilter($result->content)) {
                    $this->tokenService->refundQuota($token->id);

                    RecordTokenLogJob::dispatch(
                        tokenId: $token->id,
                        promptTopic: $prompt,
                        category: $category,
                        ipAddress: $ip,
                        aiProvider: $result->provider,
                        isFallback: $result->isFallback,
                        aiStatus: 'blocked_output',
                        errorCode: 'post_filter',
                        responseTimeMs: $result->latencyMs,
                    );

                    return response()->json([
                        'message' => 'Hasil jokes belum lolos filter keamanan kami. Tenang, kuota Anda tidak terpotong—coba topik lain ya!',
                        'code' => 'blocked_output',
                    ], 422);
                }

                RecordTokenLogJob::dispatch(
                    tokenId: $token->id,
                    promptTopic: $prompt,
                    category: $category,
                    ipAddress: $ip,
                    aiProvider: $result->provider,
                    isFallback: $result->isFallback,
                    aiStatus: 'success',
                    errorCode: null,
                    responseTimeMs: $result->latencyMs,
                );

                $historyItem = $this->historyService->push(
                    token: $token,
                    prompt: $prompt,
                    category: $category,
                    jokeContent: $result->content,
                    provider: $result->provider,
                );

                if (filled($token->subscriber_hash)) {
                    $this->leaderboardService->awardPoints(
                        subscriberHash: (string) $token->subscriber_hash,
                        subscriberLabel: $token->subscriber_label,
                        points: (int) config('aiketawa.leaderboard.points_per_ai_joke', 10),
                        aiPromptsDelta: 1,
                    );
                }

                return response()->json([
                    'joke' => $result->content,
                    'provider' => $result->provider,
                    'is_fallback' => $result->isFallback,
                    'quota' => [
                        'used_count' => $token->used_count,
                        'max_uses' => $token->max_uses,
                        'remaining_uses' => $token->remainingUses(),
                    ],
                    'history_item' => $historyItem,
                    'ai_history' => $this->historyService->list($token),
                    'leaderboard_summary' => $this->leaderboardService->getSubscriberSummary($token->subscriber_hash),
                ]);
            });
        } catch (TokenUnavailableException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->reason,
            ], $e->statusCode);
        }
    }
}
