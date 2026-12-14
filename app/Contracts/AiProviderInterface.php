<?php

namespace App\Contracts;

use App\DTOs\AiJokeResult;

interface AiProviderInterface
{
    public function name(): string;

    /**
     * @param  array{max_tokens?: int, temperature?: float, api_key?: string, model?: string, base_url?: string}  $options
     */
    public function generateJoke(string $systemPrompt, string $userPrompt, array $options = []): AiJokeResult;

    /**
     * @return array{success: bool, models: array<int, string>, error_message?: string}
     */
    public function listModels(string $apiKey, ?string $baseUrl = null): array;
}
