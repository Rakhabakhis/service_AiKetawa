<?php

namespace App\Http\Controllers\Api;

use App\Enums\SourceTrigger;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebhookTokenTriggerRequest;
use App\Jobs\ProcessWebhookTokenJob;
use App\Models\Token;
use App\Services\Token\TokenService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class WebhookTokenController extends Controller
{
    public function __construct(
        private readonly TokenService $tokenService,
    ) {}

    public function trigger(WebhookTokenTriggerRequest $request): JsonResponse
    {
        $trigger = SourceTrigger::from($request->string('source_trigger')->toString());
        $referenceId = trim($request->string('reference_id')->toString());
        $maxUses = $request->filled('max_uses') ? $request->integer('max_uses') : null;
        $expiresAt = $request->filled('expires_in_days')
            ? CarbonImmutable::now()->addDays($request->integer('expires_in_days'))
            : null;
        $metadata = $request->input('metadata');
        $deliveryMode = $request->string('delivery_mode', 'sync')->toString();

        if ($deliveryMode === 'async') {
            ProcessWebhookTokenJob::dispatch(
                sourceTrigger: $trigger->value,
                referenceId: $referenceId,
                maxUses: $maxUses,
                expiresAt: $expiresAt,
                metadata: is_array($metadata) ? $metadata : null,
            );

            return response()->json([
                'status' => 'accepted',
                'delivery_mode' => 'async',
                'reference_id' => $referenceId,
            ], 202);
        }

        $existedBefore = Token::query()
            ->where('source_trigger', $trigger)
            ->where('reference_id', $referenceId)
            ->exists();

        $token = $this->tokenService->generate(
            maxUses: $maxUses,
            sourceTrigger: $trigger,
            expiresAt: $expiresAt,
            referenceId: $referenceId,
            metadata: is_array($metadata) ? $metadata : null,
        );

        return response()->json([
            'status' => 'ok',
            'delivery_mode' => 'sync',
            'idempotent_replay' => $existedBefore,
            'token' => [
                'code' => $token->code,
                'max_uses' => $token->max_uses,
                'used_count' => $token->used_count,
                'status' => $token->status->value,
                'source_trigger' => $token->source_trigger->value,
                'reference_id' => $token->reference_id,
                'expires_at' => $token->expires_at?->toIso8601String(),
            ],
        ], $existedBefore ? 200 : 201);
    }
}
