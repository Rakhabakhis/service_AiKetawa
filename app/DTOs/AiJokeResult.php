<?php

namespace App\DTOs;

readonly class AiJokeResult
{
    public function __construct(
        public bool $success,
        public string $provider,
        public ?string $content = null,
        public int $latencyMs = 0,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public bool $isFallback = false,
    ) {}
}
