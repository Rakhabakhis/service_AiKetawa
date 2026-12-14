<?php

namespace App\Services\Content;

use App\Models\StaticJoke;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Buffers static joke likes in Redis to prevent PostgreSQL write spikes and frequent cache invalidation.
 */
class JokeLikeService
{
    public const string BUFFER_KEY = 'likes:buffer:static_jokes';

    public function __construct(
        private readonly PublicContentCacheService $cacheService,
    ) {}

    /**
     * @return array{liked: bool, already_liked: bool, likes_count: int}
     */
    public function like(StaticJoke $joke, string $ip): array
    {
        $dedupKey = "like_dedup:{$joke->id}:" . sha1($ip);
        $isFreshLike = Cache::add($dedupKey, 1, 3600);

        if ($isFreshLike) {
            Redis::hincrby(self::BUFFER_KEY, (string) $joke->id, 1);
        }

        $buffered = (int) (Redis::hget(self::BUFFER_KEY, (string) $joke->id) ?? 0);

        return [
            'liked' => true,
            'already_liked' => ! $isFreshLike,
            'likes_count' => $joke->likes_count + $buffered,
        ];
    }

    public function getBufferedCount(int $jokeId): int
    {
        return (int) (Redis::hget(self::BUFFER_KEY, (string) $jokeId) ?? 0);
    }

    /**
     * Flushes buffered like increments from Redis into PostgreSQL.
     */
    public function flushToDatabase(): int
    {
        $pending = Redis::hgetall(self::BUFFER_KEY);
        if (! is_array($pending) || $pending === []) {
            return 0;
        }

        $flushedJokes = 0;

        DB::transaction(function () use ($pending, &$flushedJokes): void {
            foreach ($pending as $jokeId => $count) {
                $increment = (int) $count;
                if ($increment <= 0) {
                    Redis::hdel(self::BUFFER_KEY, (string) $jokeId);
                    continue;
                }

                $updated = StaticJoke::query()
                    ->whereKey((int) $jokeId)
                    ->increment('likes_count', $increment);

                if ($updated > 0) {
                    $flushedJokes++;
                }

                Redis::hincrby(self::BUFFER_KEY, (string) $jokeId, -$increment);
                if ((int) Redis::hget(self::BUFFER_KEY, (string) $jokeId) <= 0) {
                    Redis::hdel(self::BUFFER_KEY, (string) $jokeId);
                }
            }
        });

        if ($flushedJokes > 0) {
            $this->cacheService->invalidateJokes();
        }

        return $flushedJokes;
    }
}
