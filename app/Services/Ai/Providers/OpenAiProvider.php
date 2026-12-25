<?php

namespace App\Services\Ai\Providers;

use App\Contracts\AiProviderInterface;
use App\DTOs\AiJokeResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenAiProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'openai';
    }

    public function generateJoke(string $systemPrompt, string $userPrompt, array $options = []): AiJokeResult
    {
        $apiKey = (string) ($options['api_key'] ?? config('aiketawa.ai.providers.openai.api_key'));
        $model = (string) ($options['model'] ?? config('aiketawa.ai.providers.openai.model', 'gpt-4o-mini'));
        $baseUrl = rtrim((string) ($options['base_url'] ?? config('aiketawa.ai.providers.openai.base_url', 'https://api.openai.com/v1')), '/');
        $timeout = (int) ($options['timeout_seconds'] ?? config('aiketawa.ai.timeout_seconds', 15));

        if ($apiKey === '') {
            return new AiJokeResult(
                success: false,
                provider: $this->name(),
                errorCode: 'missing_api_key',
                errorMessage: 'OpenAI API key is not configured.',
            );
        }

        $startedAt = hrtime(true);

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($apiKey)
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'temperature' => (float) ($options['temperature'] ?? config('aiketawa.ai.default_temperature', 0.85)),
                    'max_tokens' => (int) ($options['max_tokens'] ?? config('aiketawa.ai.default_max_tokens', 320)),
                ]);

            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

            if (! $response->successful()) {
                $status = $response->status();
                $providerMsg = mb_substr((string) data_get($response->json(), 'error.message', 'OpenAI-compatible request failed.'), 0, 200);

                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: $status === 429 ? 'rate_limited' : "http_{$status}",
                    errorMessage: $providerMsg,
                );
            }

            $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            if ($text === '') {
                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: 'empty_response',
                    errorMessage: 'OpenAI returned an empty response.',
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
                errorMessage: 'OpenAI connection timeout.',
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
        $resolvedBaseUrl = rtrim((string) ($baseUrl ?: config('aiketawa.ai.providers.openai.base_url', 'https://api.openai.com/v1')), '/');
        if ($apiKey === '') {
            return ['success' => false, 'models' => [], 'error_message' => 'API Key kosong.'];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($apiKey)
                ->get("{$resolvedBaseUrl}/models");

            if (! $response->successful()) {
                $msg = mb_substr((string) data_get($response->json(), 'error.message', "HTTP {$response->status()}"), 0, 200);

                return ['success' => false, 'models' => [], 'error_message' => $msg];
            }

            $models = collect($response->json('data', []))
                ->pluck('id')
                ->filter(static fn (mixed $id): bool => is_string($id) && trim($id) !== '')
                ->map(static fn (string $id): string => trim($id))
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
