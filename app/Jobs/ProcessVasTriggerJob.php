<?php

namespace App\Jobs;

use App\Services\Content\SiteSettingService;
use App\Services\Vas\VasCallbackService;
use App\Services\Vas\VasTriggerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;

class ProcessVasTriggerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {
        $this->onQueue('webhooks');
    }

    public function handle(
        VasTriggerService $vasTriggerService,
        VasCallbackService $callbackService,
        SiteSettingService $settingService,
    ): void {
        $result = $vasTriggerService->execute($this->payload);

        if ($settingService->getVasCallbackUrl() !== null) {
            $callbackService->sendSignedWebhook(
                event: 'vas.trigger.completed',
                data: Arr::except($result, ['ok', 'http_status']),
            );
        }
    }
}
