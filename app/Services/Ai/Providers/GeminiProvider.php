<?php

namespace App\Services\Ai\Providers;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function generateJoke(string $systemPrompt, string $userPrompt, array $options = []): AiJokeResult
    {
        $apiKey = (string) config('aiketawa.ai.providers.gemini.api_key');
        $model = (string) config('aiketawa.ai.providers.gemini.model', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('aiketawa.ai.providers.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('aiketawa.ai.timeout_seconds', 15);

        if ($apiKey === '') {
            return new AiJokeResult(
                success: false,
                provider: $this->name(),
                errorCode: 'missing_api_key',
                errorMessage: 'Gemini API key is not configured.',
            );
        }

        $generationConfig = [
            'temperature' => (float) ($options['temperature'] ?? config('aiketawa.ai.default_temperature', 0.85)),
            'maxOutputTokens' => (int) ($options['max_tokens'] ?? config('aiketawa.ai.default_max_tokens', 320)),
        ];

        if (str_contains($model, '2.5')) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post("{$baseUrl}/models/{$model}:generateContent", [
                    'systemInstruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $userPrompt]],
                        ],
                    ],
                    'generationConfig' => $generationConfig,
                ]);

            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

            if (! $response->successful()) {
                $status = $response->status();

                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: $status === 429 ? 'rate_limited' : "http_{$status}",
                    errorMessage: 'Gemini request failed.',
                );
            }

            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            if ($text === '') {
                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: 'empty_response',
                    errorMessage: 'Gemini returned an empty response.',
                );
            }

            return new AiJokeResult(
                success: true,
                provider: $this->name(),
                content: $text,
                latencyMs: $latencyMs,
            );
        } catch (ConnectionException) {
            return new AiJokeResult(
                success: false,
                provider: $this->name(),
                latencyMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
                errorCode: 'timeout',
                errorMessage: 'Gemini connection timeout.',
            );
        } catch (Throwable $e) {
            return new AiJokeResult(
                success: false,
                provider: $this->name(),
                latencyMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
                errorCode: 'exception',
                errorMessage: $e->getMessage(),
            );
        }
    }
}
