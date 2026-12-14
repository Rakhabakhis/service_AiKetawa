<?php

namespace App\Contracts;

use App\DTOs\AiJokeResult;

interface AiProviderInterface
{
    public function name(): string;

    /**
     * @param  array{max_tokens?: int, temperature?: float}  $options
     */
    public function generateJoke(string $systemPrompt, string $userPrompt, array $options = []): AiJokeResult;
}
