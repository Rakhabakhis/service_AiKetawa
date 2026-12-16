<?php

namespace App\Services\Monitoring;

use App\Notifications\SystemHealthAlertNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class AlertingService
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function notifyAiOutage(string $title, string $details, array $context = []): void
    {
        $this->dispatchAlert('alert:ai_outage', $title, $details, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function notifySecurityEvent(string $eventKey, string $title, string $details, array $context = []): void
    {
        $this->dispatchAlert("alert:security:{$eventKey}", $title, $details, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function dispatchAlert(string $cacheKey, string $title, string $details, array $context = []): void
    {
        $throttleSeconds = (int) config('aiketawa.alerting.throttle_seconds', 300);

        if (! Cache::add($cacheKey, 1, $throttleSeconds)) {
            return;
        }

        $email = (string) config('aiketawa.alerting.email', '');
        if ($email !== '') {
            Notification::route('mail', $email)
                ->notify(new SystemHealthAlertNotification($title, $details, $context));
        }

        $webhookUrl = (string) config('aiketawa.alerting.webhook_url', '');
        if ($webhookUrl !== '') {
            try {
                Http::timeout(5)->post($webhookUrl, [
                    'text' => "*[AI Ketawa Alert]* {$title}\n{$details}",
                    'context' => $context,
                ]);
            } catch (Throwable $e) {
                Log::warning('Failed to send alerting webhook.', ['error' => $e->getMessage()]);
            }
        }
    }
}
