<?php

namespace App\Services\Ai\Providers;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class GeminiProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function generateJoke(string $systemPrompt, string $userPrompt, array $options = []): AiJokeResult
    {
        $apiKey = (string) ($options['api_key'] ?? config('aiketawa.ai.providers.gemini.api_key'));
        $model = (string) ($options['model'] ?? config('aiketawa.ai.providers.gemini.model', 'gemini-2.5-flash'));
        $baseUrl = rtrim((string) ($options['base_url'] ?? config('aiketawa.ai.providers.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta')), '/');
        $timeout = (int) ($options['timeout_seconds'] ?? config('aiketawa.ai.timeout_seconds', 15));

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

        $strictSafety = (bool) ($options['strict_safety'] ?? false);
        $threshold = $strictSafety ? 'BLOCK_LOW_AND_ABOVE' : 'BLOCK_MEDIUM_AND_ABOVE';

        $safetySettings = [
            ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => $threshold],
            ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => $threshold],
            ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => $threshold],
            ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => $threshold],
        ];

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
                    'safetySettings' => $safetySettings,
                    'generationConfig' => $generationConfig,
                ]);

            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

            if (! $response->successful()) {
                $status = $response->status();
                $providerMsg = mb_substr((string) data_get($response->json(), 'error.message', 'Gemini request failed.'), 0, 200);

                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: $status === 429 ? 'rate_limited' : "http_{$status}",
                    errorMessage: $providerMsg,
                );
            }

            $payload = $response->json();
            $finishReason = strtoupper((string) data_get($payload, 'candidates.0.finishReason', ''));
            $blockReason = strtoupper((string) data_get($payload, 'promptFeedback.blockReason', ''));

            if ($finishReason === 'SAFETY' || $blockReason !== '') {
                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: 'safety_blocked',
                    errorMessage: 'Konten diblokir oleh safety filter Gemini.',
                );
            }

            $text = trim((string) data_get($payload, 'candidates.0.content.parts.0.text', ''));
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

    public function listModels(string $apiKey, ?string $baseUrl = null): array
    {
        $resolvedBaseUrl = rtrim((string) ($baseUrl ?: config('aiketawa.ai.providers.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta')), '/');
        if ($apiKey === '') {
            return ['success' => false, 'models' => [], 'error_message' => 'API Key kosong.'];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->get("{$resolvedBaseUrl}/models");

            if (! $response->successful()) {
                $msg = mb_substr((string) data_get($response->json(), 'error.message', "HTTP {$response->status()}"), 0, 200);

                return ['success' => false, 'models' => [], 'error_message' => $msg];
            }

            $models = collect($response->json('models', []))
                ->filter(static fn (mixed $item): bool => is_array($item) && in_array('generateContent', $item['supportedGenerationMethods'] ?? [], true))
                ->map(static fn (array $item): string => Str::after((string) ($item['name'] ?? ''), 'models/'))
                ->filter(static fn (string $id): bool => trim($id) !== '')
                ->unique()
                ->sort()
                ->values()
                ->all();

            return ['success' => true, 'models' => $models];
        } catch (Throwable $e) {
            return ['success' => false, 'models' => [], 'error_message' => mb_substr($e->getMessage(), 0, 200)];
        }
    }
}
