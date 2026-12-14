<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemHealthAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $title,
        public readonly string $details,
        public readonly array $context = [],
    ) {
        $this->onQueue('default');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject("[AI Ketawa Alert] {$this->title}")
            ->line($this->details);

        foreach ($this->context as $key => $value) {
            $mail->line("{$key}: " . (is_scalar($value) ? (string) $value : json_encode($value)));
        }

        return $mail;
    }
}
