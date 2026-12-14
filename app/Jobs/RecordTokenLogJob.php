<?php

namespace App\Jobs;

use App\Models\TokenLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordTokenLogJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $tokenId,
        public readonly string $promptTopic,
        public readonly ?string $category,
        public readonly ?string $ipAddress,
        public readonly string $aiProvider,
        public readonly bool $isFallback,
        public readonly string $aiStatus,
        public readonly ?string $errorCode,
        public readonly int $responseTimeMs,
    ) {
        $this->onQueue('token_logs');
    }

    public function handle(): void
    {
        TokenLog::query()->create([
            'token_id' => $this->tokenId,
            'prompt_topic' => mb_substr($this->promptTopic, 0, 300),
            'category' => $this->category ? mb_substr($this->category, 0, 64) : null,
            'ip_address' => $this->ipAddress,
            'ai_provider' => mb_substr($this->aiProvider, 0, 64),
            'is_fallback' => $this->isFallback,
            'ai_status' => mb_substr($this->aiStatus, 0, 32),
            'error_code' => $this->errorCode ? mb_substr($this->errorCode, 0, 64) : null,
            'response_time_ms' => max(0, $this->responseTimeMs),
            'created_at' => now(),
        ]);
    }
}
