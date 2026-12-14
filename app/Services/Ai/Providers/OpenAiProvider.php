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
        $apiKey = (string) config('aiketawa.ai.providers.openai.api_key');
        $model = (string) config('aiketawa.ai.providers.openai.model', 'gpt-4o-mini');
        $baseUrl = rtrim((string) config('aiketawa.ai.providers.openai.base_url', 'https://api.openai.com/v1'), '/');
        $timeout = (int) config('aiketawa.ai.timeout_seconds', 15);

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

                return new AiJokeResult(
                    success: false,
                    provider: $this->name(),
                    latencyMs: $latencyMs,
                    errorCode: $status === 429 ? 'rate_limited' : "http_{$status}",
                    errorMessage: 'OpenAI request failed.',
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
}
