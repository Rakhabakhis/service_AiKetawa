<?php

namespace App\Filament\Pages\Auth;

use App\Services\Monitoring\AlertingService;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Hardened admin login enforcing per-email + per-IP progressive lockout (15 min)
 * alongside Filament's built-in 5/min rate limiter, Timebox, and MFA challenge protection.
 */
class AdminLogin extends Login
{
    private const int EMAIL_MAX_ATTEMPTS = 10;

    private const int IP_LONG_MAX_ATTEMPTS = 15;

    private const int LOCKOUT_DECAY_SECONDS = 900;

    private const int ALERT_THRESHOLD = 5;

    public function authenticate(): ?LoginResponse
    {
        $isMfaStage = $this->isSubmittingMultiFactorChallenge();
        $email = mb_strtolower(trim((string) ($this->data['email'] ?? '')));
        $ip = (string) request()->ip();

        $emailLockKey = $this->emailLockKey($email);
        $ipLockKey = $this->ipLongLockKey($ip);

        if (! $isMfaStage && $this->isBlockedByProgressiveLockout($email, $ip, $emailLockKey, $ipLockKey)) {
            return null;
        }

        try {
            $response = parent::authenticate();
        } catch (ValidationException $exception) {
            if (! $isMfaStage) {
                $this->recordFailedPasswordAttempt($email, $ip, $emailLockKey, $ipLockKey);
            }

            throw $exception;
        }

        if ($response instanceof LoginResponse) {
            if ($email !== '') {
                RateLimiter::clear($emailLockKey);
            }
            RateLimiter::clear($ipLockKey);
            $this->clearRateLimiter('authenticate');

            Log::info('Admin login succeeded.', [
                'ip' => $ip,
                'email_masked' => $this->maskEmail($email),
            ]);
        }

        return $response;
    }

    private function isBlockedByProgressiveLockout(string $email, string $ip, string $emailLockKey, string $ipLockKey): bool
    {
        $waitSeconds = 0;

        if ($email !== '' && RateLimiter::tooManyAttempts($emailLockKey, self::EMAIL_MAX_ATTEMPTS)) {
            $waitSeconds = max($waitSeconds, RateLimiter::availableIn($emailLockKey));
        }

        if (RateLimiter::tooManyAttempts($ipLockKey, self::IP_LONG_MAX_ATTEMPTS)) {
            $waitSeconds = max($waitSeconds, RateLimiter::availableIn($ipLockKey));
        }

        if ($waitSeconds <= 0) {
            return false;
        }

        $minutes = max(1, (int) ceil($waitSeconds / 60));

        Notification::make()
            ->title('Terlalu banyak percobaan login gagal')
            ->body("Akses login dikunci sementara demi keamanan. Silakan coba lagi dalam {$minutes} menit ({$waitSeconds} detik).")
            ->danger()
            ->send();

        return true;
    }

    private function recordFailedPasswordAttempt(string $email, string $ip, string $emailLockKey, string $ipLockKey): void
    {
        $emailHits = 0;
        if ($email !== '') {
            $emailHits = RateLimiter::hit($emailLockKey, self::LOCKOUT_DECAY_SECONDS);
        }

        $ipHits = RateLimiter::hit($ipLockKey, self::LOCKOUT_DECAY_SECONDS);
        $maskedEmail = $this->maskEmail($email);

        Log::warning('Admin login failed attempt.', [
            'ip' => $ip,
            'email_masked' => $maskedEmail,
            'email_attempts' => $emailHits,
            'ip_attempts' => $ipHits,
        ]);

        if ($emailHits >= self::ALERT_THRESHOLD || $ipHits >= (self::ALERT_THRESHOLD + 3)) {
            $eventScope = $email !== '' ? sha1($email) : sha1($ip);

            app(AlertingService::class)->notifySecurityEvent(
                eventKey: "admin_bruteforce:{$eventScope}",
                title: 'Deteksi Percobaan Brute-Force Login Admin',
                details: "Terdeteksi {$emailHits} percobaan gagal untuk {$maskedEmail} dan {$ipHits} percobaan dari IP {$ip}.",
                context: [
                    'ip' => $ip,
                    'email_masked' => $maskedEmail,
                    'email_attempts' => $emailHits,
                    'ip_attempts' => $ipHits,
                ],
            );
        }
    }

    private function emailLockKey(string $email): string
    {
        return 'admin_login:email_lock:' . sha1($email !== '' ? $email : 'empty');
    }

    private function ipLongLockKey(string $ip): string
    {
        return 'admin_login:ip_long_lock:' . sha1($ip !== '' ? $ip : 'unknown');
    }

    private function maskEmail(string $email): string
    {
        if ($email === '' || ! str_contains($email, '@')) {
            return '***';
        }

        [$local, $domain] = explode('@', $email, 2);
        $prefix = mb_substr($local, 0, min(2, mb_strlen($local)));

        return "{$prefix}***@{$domain}";
    }
}
