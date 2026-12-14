<?php

namespace App\Console\Commands;

use App\Models\TokenLog;
use Illuminate\Console\Command;

class AnonymizeOldTokenLogsCommand extends Command
{
    protected $signature = 'logs:anonymize-ips';

    protected $description = 'Mask IP addresses on token_logs older than retention policy in chunks';

    public function handle(): int
    {
        $days = (int) config('aiketawa.retention.log_ip_anonymize_days', 14);
        $cutoff = now()->subDays($days);
        $updated = 0;

        TokenLog::query()
            ->whereNotNull('ip_address')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(1000, function ($logs) use (&$updated): void {
                foreach ($logs as $log) {
                    $masked = $this->maskIp((string) $log->ip_address);
                    if ($masked !== $log->ip_address) {
                        $log->ip_address = $masked;
                        $log->save();
                        $updated++;
                    }
                }
            });

        $this->info("Masked IP addresses on {$updated} token log row(s).");

        return self::SUCCESS;
    }

    private function maskIp(string $ip): string
    {
        // PostgreSQL INET values may include CIDR suffix; strip before parsing.
        $clean = explode('/', $ip)[0];

        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $clean);
            $parts[3] = '0';

            return implode('.', $parts);
        }

        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($clean);
            if ($packed === false) {
                return $clean;
            }

            // Zero out last 80 bits (/48 prefix)
            $masked = substr($packed, 0, 6) . str_repeat("\0", 10);

            return inet_ntop($masked) ?: $clean;
        }

        return $clean;
    }
}
