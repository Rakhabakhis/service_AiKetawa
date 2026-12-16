<?php

namespace App\Services\Security;

use Closure;

/**
 * Shared SSRF-safe HTTPS external URL validator used for AI base URLs and VAS callbacks.
 */
class ExternalHttpsUrlValidator
{
    public static function filamentRule(string $fieldLabel = 'URL'): Closure
    {
        return static fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($fieldLabel): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $error = self::validateError($value, $fieldLabel);
            if ($error !== null) {
                $fail($error);
            }
        };
    }

    public static function validateError(string $url, string $fieldLabel = 'URL'): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return "{$fieldLabel} tidak boleh kosong.";
        }

        $parts = parse_url($trimmed);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https') {
            return "{$fieldLabel} wajib menggunakan protokol HTTPS.";
        }

        if (
            $host === ''
            || $host === 'localhost'
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            return "{$fieldLabel} tidak boleh mengarah ke host lokal atau internal.";
        }

        if (filter_var($host, FILTER_VALIDATE_IP) && ! self::isPublicIp($host)) {
            return "{$fieldLabel} tidak boleh mengarah ke IP privat atau internal.";
        }

        return null;
    }

    public static function isSafeForDispatch(string $url): bool
    {
        if (self::validateError($url) !== null) {
            return false;
        }

        $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host);
        }

        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) {
            foreach ($resolved as $ip) {
                if (! self::isPublicIp($ip)) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
