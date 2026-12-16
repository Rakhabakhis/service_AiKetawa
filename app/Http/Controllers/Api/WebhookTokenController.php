<?php

namespace App\Http\Controllers\Api;

use App\Enums\SourceTrigger;
use App\Http\Controllers\Controller;
use App\Http\Requests\VasTriggerRequest;
use App\Http\Requests\WebhookTokenTriggerRequest;
use App\Jobs\ProcessVasTriggerJob;
use App\Jobs\ProcessWebhookTokenJob;
use App\Models\Token;
use App\Models\VasTrigger;
use App\Services\Token\TokenService;
use App\Services\Vas\VasTriggerService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class WebhookTokenController extends Controller
{
    public function __construct(
        private readonly TokenService $tokenService,
        private readonly VasTriggerService $vasTriggerService,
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

        $rawSubscriber = $request->input('subscriber_id')
            ?? $request->input('shdc_token')
            ?? $request->input('msisdn');
        $subscriber = $this->vasTriggerService->normalizeSubscriberIdentity(
            is_string($rawSubscriber) ? $rawSubscriber : null,
        );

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
            subscriberHash: $subscriber['hash'] ?? null,
            subscriberLabel: $subscriber['label'] ?? null,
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
                'subscriber_label' => $token->subscriber_label,
                'expires_at' => $token->expires_at?->toIso8601String(),
            ],
        ], $existedBefore ? 200 : 201);
    }

    public function ping(Request $request): JsonResponse
    {
        $postgresStatus = 'ok';
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $postgresStatus = 'error';
        }

        $redisStatus = 'ok';
        try {
            Redis::ping();
        } catch (Throwable) {
            $redisStatus = 'error';
        }

        $headerTs = $request->header('X-Webhook-Timestamp');
        $clockSkewSeconds = is_string($headerTs) && ctype_digit($headerTs)
            ? abs(now()->timestamp - (int) $headerTs)
            : 0;

        $triggerCheck = null;
        if ($request->filled('trigger_code')) {
            $code = strtoupper(trim((string) $request->input('trigger_code')));
            $trigger = VasTrigger::query()->where('trigger_code', $code)->first();
            $triggerCheck = $trigger ? [
                'trigger_code' => $trigger->trigger_code,
                'exists' => true,
                'is_active' => (bool) $trigger->is_active,
                'event_type' => $trigger->event_type,
                'action_type' => $trigger->action_type,
            ] : [
                'trigger_code' => $code,
                'exists' => false,
                'is_active' => false,
            ];
        }

        $allHealthy = $postgresStatus === 'ok' && $redisStatus === 'ok';

        return response()->json([
            'status' => $allHealthy ? 'connected' : 'degraded',
            'authenticated' => true,
            'message' => $allHealthy
                ? 'Koneksi & signature HMAC-SHA256 Dashboard VAS ke AI Ketawa terhubung dengan baik.'
                : 'Signature terotentikasi, namun salah satu service internal mengalami gangguan.',
            'server_time' => now('Asia/Jakarta')->toIso8601String(),
            'clock_skew_seconds' => $clockSkewSeconds,
            'client_ip' => $request->ip(),
            'services' => [
                'postgres' => $postgresStatus,
                'redis' => $redisStatus,
            ],
            'active_triggers_count' => VasTrigger::query()->where('is_active', true)->count(),
            'trigger_check' => $triggerCheck,
        ], $allHealthy ? 200 : 503);
    }

    public function vasTrigger(VasTriggerRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $isDryRun = (bool) ($validated['dry_run'] ?? false);
        $deliveryMode = (string) ($validated['delivery_mode'] ?? 'sync');

        if ($deliveryMode === 'async' && ! $isDryRun) {
            $triggerCode = strtoupper(trim((string) $validated['trigger_code']));
            $trigger = VasTrigger::query()->where('trigger_code', $triggerCode)->first();

            if (! $trigger) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'trigger_not_found',
                    'message' => "Mapping trigger '{$triggerCode}' tidak ditemukan.",
                ], 404);
            }

            if (! $trigger->is_active) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'trigger_inactive',
                    'message' => "Mapping trigger '{$triggerCode}' sedang dinonaktifkan di CMS.",
                ], 422);
            }

            ProcessVasTriggerJob::dispatch($validated);

            return response()->json([
                'status' => 'accepted',
                'delivery_mode' => 'async',
                'trigger_code' => $triggerCode,
                'reference_id' => trim((string) $validated['reference_id']),
            ], 202);
        }

        $result = $this->vasTriggerService->execute($validated, dryRun: $isDryRun);
        $status = (int) ($result['http_status'] ?? 200);
        $body = Arr::except($result, ['ok', 'http_status']);

        if (! ($result['ok'] ?? false)) {
            $body = ['status' => 'error', ...$body];
        }

        return response()->json($body, $status);
    }
}
