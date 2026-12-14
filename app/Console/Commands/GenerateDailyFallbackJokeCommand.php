<?php

namespace App\Console\Commands;

use App\Enums\AccessLevel;
use App\Models\Category;
use App\Models\StaticJoke;
use App\Services\Ai\AiProviderManager;
use App\Services\Ai\ContentGuardrailService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateDailyFallbackJokeCommand extends Command
{
    protected $signature = 'jokes:daily-fallback';

    protected $description = 'Generate a daily featured joke via AI only if no curated daily joke is scheduled for today';

    public function handle(AiProviderManager $aiManager, ContentGuardrailService $guardrail): int
    {
        $todayStart = now('Asia/Jakarta')->startOfDay();
        $todayEnd = now('Asia/Jakarta')->endOfDay();

        $alreadyScheduled = StaticJoke::query()
            ->dailyFeatured()
            ->whereBetween('published_at', [$todayStart, $todayEnd])
            ->exists();

        if ($alreadyScheduled) {
            $this->info('Daily featured joke already scheduled for today. Skipping AI fallback.');

            return self::SUCCESS;
        }

        $category = Category::query()->orderBy('sort_order')->first();
        if (! $category) {
            $this->warn('No categories found; cannot create fallback daily joke.');

            return self::SUCCESS;
        }

        $result = $aiManager->generateJoke(
            'Buat 1 jokes harian yang segar dan relate dengan kehidupan sehari-hari di Indonesia.',
            $category->name,
        );

        if (! $result->success || $result->content === null) {
            $this->warn("AI fallback failed ({$result->errorCode}); skipping today's auto-joke.");

            return self::SUCCESS;
        }

        if (! $guardrail->passesPostFilter($result->content)) {
            $this->warn('Generated daily joke did not pass post-filter guardrail.');

            return self::SUCCESS;
        }

        StaticJoke::query()->create([
            'category_id' => $category->id,
            'slug' => 'jokes-harian-' . now('Asia/Jakarta')->format('Y-m-d') . '-' . Str::lower(Str::random(4)),
            'content' => $result->content,
            'access_level' => AccessLevel::Public,
            'is_daily_featured' => true,
            'published_at' => now(),
        ]);

        $this->info('Daily fallback joke generated and published.');

        return self::SUCCESS;
    }
}
