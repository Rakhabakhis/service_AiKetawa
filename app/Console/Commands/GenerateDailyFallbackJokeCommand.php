<?php

namespace App\Console\Commands;

use App\Services\Content\DailyStaticJokeGeneratorService;
use Illuminate\Console\Command;

class GenerateDailyFallbackJokeCommand extends Command
{
    protected $signature = 'jokes:daily-fallback {--force : Abaikan toggle nonaktif di Pengaturan Sistem & AI}';

    protected $description = 'Generate 1 unique, guardrail-safe daily joke per category for today (WIB)';

    public function handle(DailyStaticJokeGeneratorService $generator): int
    {
        $result = $generator->generateForToday(ignoreDisabledSetting: (bool) $this->option('force'));

        if ($result['disabled']) {
            $this->info('Auto-generate harian dinonaktifkan di Pengaturan Sistem & AI.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Selesai (%s / %s): %d dibuat, %d dilewati, %d gagal.',
            $result['publish_mode'],
            $result['featured_mode'],
            $result['created'],
            $result['skipped'],
            $result['failed'],
        ));

        foreach ($result['details'] as $detail) {
            $this->line(" - {$detail}");
        }

        return self::SUCCESS;
    }
}
