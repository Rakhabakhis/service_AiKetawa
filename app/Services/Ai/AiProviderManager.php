<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use App\Services\Content\SiteSettingService;
use App\Services\Monitoring\AlertingService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Stateless orchestrator that executes primary AI provider calls with multi-key failover and provider fallback.
 */
class AiProviderManager
{
    public function __construct(
        private readonly SiteSettingService $settingService,
        private readonly AlertingService $alertingService,
        private readonly AiKeyPoolService $keyPoolService,
    ) {}

    /**
     * @param  array{system_prompt?: string, strict_safety?: bool, max_tokens?: int, temperature?: float, timeout_seconds?: int}  $extraOptions
     */
    public function generateJoke(string $userPrompt, ?string $category = null, array $extraOptions = []): AiJokeResult
    {
        $aiConfig = $this->settingService->getAiConfig();
        $systemPrompt = isset($extraOptions['system_prompt']) && trim((string) $extraOptions['system_prompt']) !== ''
            ? (string) $extraOptions['system_prompt']
            : $this->settingService->getSystemPrompt();

        $formattedPrompt = $category
            ? "Kategori/Mood: {$category}\nPermintaan: {$userPrompt}"
            : $userPrompt;

        $baseOptions = [
            'max_tokens' => (int) ($extraOptions['max_tokens'] ?? $aiConfig['max_tokens']),
            'temperature' => (float) ($extraOptions['temperature'] ?? $aiConfig['temperature']),
            'strict_safety' => (bool) ($extraOptions['strict_safety'] ?? false),
            'timeout_seconds' => max(5, min(90, (int) ($extraOptions['timeout_seconds'] ?? config('aiketawa.ai.timeout_seconds', 15)))),
        ];

        $primaryName = $aiConfig['primary_provider'];
        $fallbackName = $aiConfig['fallback_provider'];

        $primaryResult = $this->executeWithKeyPool($primaryName, $systemPrompt, $formattedPrompt, $baseOptions);

        if ($primaryResult->success) {
            return $primaryResult;
        }

        Log::warning('Primary AI provider failed, attempting fallback.', [
            'primary' => $primaryName,
            'error_code' => $primaryResult->errorCode,
            'error_message' => $primaryResult->errorMessage,
            'latency_ms' => $primaryResult->latencyMs,
        ]);

        if ($fallbackName === '' || $fallbackName === $primaryName) {
            return $primaryResult;
        }

        $fallbackResult = $this->executeWithKeyPool($fallbackName, $systemPrompt, $formattedPrompt, $baseOptions);

        if ($fallbackResult->success) {
            return new AiJokeResult(
                success: true,
                provider: $fallbackResult->provider,
                content: $fallbackResult->content,
                latencyMs: $fallbackResult->latencyMs,
                isFallback: true,
            );
        }

        Log::error('Both primary and fallback AI providers failed.', [
            'primary' => $primaryName,
            'primary_error' => $primaryResult->errorCode,
            'primary_message' => $primaryResult->errorMessage,
            'fallback' => $fallbackName,
            'fallback_error' => $fallbackResult->errorCode,
            'fallback_message' => $fallbackResult->errorMessage,
        ]);

        $this->alertingService->notifyAiOutage(
            title: 'Seluruh Provider AI Gagal Merespons',
            details: 'Provider utama dan fallback sama-sama gagal. Periksa kuota API atau status penyedia AI.',
            context: [
                'primary' => $primaryName,
                'primary_error' => $primaryResult->errorCode,
                'fallback' => $fallbackName,
                'fallback_error' => $fallbackResult->errorCode,
            ],
        );

        return new AiJokeResult(
            success: false,
            provider: $fallbackResult->provider,
            latencyMs: $primaryResult->latencyMs + $fallbackResult->latencyMs,
            errorCode: $fallbackResult->errorCode,
            errorMessage: $fallbackResult->errorMessage,
            isFallback: true,
        );
    }

    public function resolveProvider(string $name): AiProviderInterface
    {
        return match (strtolower(trim($name))) {
            'gemini' => app(GeminiProvider::class),
            'openai' => app(OpenAiProvider::class),
            default => throw new InvalidArgumentException("Unsupported AI provider: {$name}"),
        };
    }

    /**
     * @param  array{max_tokens: int, temperature: float}  $baseOptions
     */
    private function executeWithKeyPool(
        string $providerName,
        string $systemPrompt,
        string $formattedPrompt,
        array $baseOptions,
    ): AiJokeResult {
        $provider = $this->resolveProvider($providerName);
        $candidates = $this->keyPoolService->getCandidates($providerName);

        if ($candidates === []) {
            return $provider->generateJoke($systemPrompt, $formattedPrompt, $baseOptions);
        }

        $maxAttempts = max(1, (int) config('aiketawa.ai.max_attempts_per_provider', 2));
        $attempts = array_slice($candidates, 0, $maxAttempts);

        $totalLatencyMs = 0;
        $lastResult = null;

        foreach ($attempts as $candidate) {
            $options = $baseOptions;
            $options['api_key'] = $candidate['api_key'];
            if ($candidate['model'] !== null) {
                $options['model'] = $candidate['model'];
            }
            if ($candidate['base_url'] !== null) {
                $options['base_url'] = $candidate['base_url'];
            }

            $result = $provider->generateJoke($systemPrompt, $formattedPrompt, $options);
            $totalLatencyMs += $result->latencyMs;
            $lastResult = $result;

            if ($result->success) {
                $this->keyPoolService->markSuccess($candidate['db_id']);

                return new AiJokeResult(
                    success: true,
                    provider: $result->provider,
                    content: $result->content,
                    latencyMs: $totalLatencyMs,
                );
            }

            $this->keyPoolService->markFailure($candidate['db_id'], $candidate['cooldown_key'], $result->errorCode);
        }

        return new AiJokeResult(
            success: false,
            provider: $lastResult?->provider ?? $providerName,
            latencyMs: $totalLatencyMs,
            errorCode: $lastResult?->errorCode ?? 'failed',
            errorMessage: $lastResult?->errorMessage,
        );
    }
}
