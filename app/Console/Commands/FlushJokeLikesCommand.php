<?php

namespace App\Console\Commands;

use App\Services\Content\JokeLikeService;
use Illuminate\Console\Command;

class FlushJokeLikesCommand extends Command
{
    protected $signature = 'jokes:flush-likes';

    protected $description = 'Flush buffered static joke likes from Redis to PostgreSQL';

    public function handle(JokeLikeService $likeService): int
    {
        $flushed = $likeService->flushToDatabase();
        $this->info("Flushed likes for {$flushed} static joke(s).");

        return self::SUCCESS;
    }
}
