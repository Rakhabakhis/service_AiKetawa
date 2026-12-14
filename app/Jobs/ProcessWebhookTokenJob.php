<?php

namespace App\Jobs;

use App\Enums\SourceTrigger;
use App\Services\Token\TokenService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWebhookTokenJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public readonly string $sourceTrigger,
        public readonly string $referenceId,
        public readonly ?int $maxUses = null,
        public readonly ?CarbonImmutable $expiresAt = null,
        public readonly ?array $metadata = null,
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(TokenService $tokenService): void
    {
        $tokenService->generate(
            maxUses: $this->maxUses,
            sourceTrigger: SourceTrigger::from($this->sourceTrigger),
            expiresAt: $this->expiresAt,
            referenceId: $this->referenceId,
            metadata: $this->metadata,
        );
    }
}
