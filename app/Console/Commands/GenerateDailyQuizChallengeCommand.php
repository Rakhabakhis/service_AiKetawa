<?php

namespace App\Console\Commands;

use App\Services\Content\DailyQuizChallengeGeneratorService;
use Illuminate\Console\Command;

class GenerateDailyQuizChallengeCommand extends Command
{
    protected $signature = 'quizzes:daily-generate {--force : Abaikan toggle nonaktif dan buat paket tambahan untuk hari ini}';

    protected $description = 'Generate 1 daily AI challenge quiz package (default 10 questions) with guardrail verification';

    public function handle(DailyQuizChallengeGeneratorService $generator): int
    {
        $force = (bool) $this->option('force');
        $result = $generator->generateForToday(
            ignoreDisabledSetting: $force,
            forceAdditional: $force,
        );

        if ($result['disabled']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        if ($result['quiz_id'] === null && ! $result['skipped']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);

        return self::SUCCESS;
    }
}
