<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TokenUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\VerifyTurnstile;
use App\Http\Requests\VerifyTokenRequest;
use App\Models\Token;
use App\Services\Ai\AiGenerationHistoryService;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Token\TokenService;
use App\Services\Token\TokenSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TokenAuthController extends Controller
{
    public function __construct(
        private readonly TokenService $tokenService,
        private readonly TokenSessionService $tokenSessionService,
        private readonly AiGenerationHistoryService $historyService,
        private readonly LeaderboardService $leaderboardService,
    ) {}

    public function verify(VerifyTokenRequest $request): JsonResponse
    {
        $ip = (string) $request->ip();

        try {
            $token = $this->tokenService->verify($request->string('token_code')->toString());
            Cache::forget(VerifyTurnstile::failureCacheKey($ip));

            $cookie = $this->tokenSessionService->makeCookie($token->code, $request);

            return response()
                ->json([
                    'valid' => true,
                    'message' => 'Token aktif dan siap digunakan.',
                    'token' => $this->formatTokenPayload($token),
                    'ai_history' => $this->historyService->list($token),
                    'leaderboard_summary' => $this->leaderboardService->getSubscriberSummary($token->subscriber_hash),
                ])
                ->withCookie($cookie);
        } catch (TokenUnavailableException $e) {
            $key = VerifyTurnstile::failureCacheKey($ip);
            $failures = (int) Cache::get($key, 0) + 1;
            Cache::put($key, $failures, now()->addMinutes(15));

            return response()->json([
                'valid' => false,
                'message' => $e->getMessage(),
                'code' => $e->reason,
                'turnstile_required' => VerifyTurnstile::requiresChallenge($ip),
            ], $e->statusCode);
        }
    }

    public function status(Request $request): JsonResponse
    {
        $code = $this->tokenSessionService->getCodeFromRequest($request);
        if ($code === null) {
            return response()->json([
                'authenticated' => false,
                'token' => null,
            ]);
        }

        $token = $this->tokenService->findAndSyncExpiration($code);
        if (! $token) {
            return response()
                ->json([
                    'authenticated' => false,
                    'token' => null,
                ])
                ->withCookie($this->tokenSessionService->forgetCookie());
        }

        return response()->json([
            'authenticated' => true,
            'token' => $this->formatTokenPayload($token),
            'ai_history' => $this->historyService->list($token),
            'leaderboard_summary' => $this->leaderboardService->getSubscriberSummary($token->subscriber_hash),
        ]);
    }

    public function logout(): JsonResponse
    {
        return response()
            ->json([
                'message' => 'Sesi token telah dihapus.',
            ])
            ->withCookie($this->tokenSessionService->forgetCookie());
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTokenPayload(Token $token): array
    {
        return [
            'code' => $token->code,
            'status' => $token->status->value,
            'status_label' => $token->status->label(),
            'max_uses' => $token->max_uses,
            'used_count' => $token->used_count,
            'remaining_uses' => $token->remainingUses(),
            'subscriber_label' => $token->subscriber_label,
            'expires_at' => $token->expires_at?->toIso8601String(),
        ];
    }
}
