<?php

namespace App\Services\Ai;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use App\Services\Content\SiteSettingService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Stateless orchestrator that executes primary AI provider calls with automatic fallback.
 */
class AiProviderManager
{
    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    public function generateJoke(string $userPrompt, ?string $category = null): AiJokeResult
    {
        $aiConfig = $this->settingService->getAiConfig();
        $systemPrompt = $this->settingService->getSystemPrompt();

        $formattedPrompt = $category
            ? "Kategori/Mood: {$category}\nPermintaan: {$userPrompt}"
            : $userPrompt;

        $options = [
            'max_tokens' => $aiConfig['max_tokens'],
            'temperature' => $aiConfig['temperature'],
        ];

        $primaryName = $aiConfig['primary_provider'];
        $fallbackName = $aiConfig['fallback_provider'];

        $primaryResult = $this->resolveProvider($primaryName)
            ->generateJoke($systemPrompt, $formattedPrompt, $options);

        if ($primaryResult->success) {
            return $primaryResult;
        }

        Log::warning('Primary AI provider failed, attempting fallback.', [
            'primary' => $primaryName,
            'error_code' => $primaryResult->errorCode,
            'latency_ms' => $primaryResult->latencyMs,
        ]);

        if ($fallbackName === '' || $fallbackName === $primaryName) {
            return $primaryResult;
        }

        $fallbackResult = $this->resolveProvider($fallbackName)
            ->generateJoke($systemPrompt, $formattedPrompt, $options);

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
            'fallback' => $fallbackName,
            'fallback_error' => $fallbackResult->errorCode,
        ]);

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
}
