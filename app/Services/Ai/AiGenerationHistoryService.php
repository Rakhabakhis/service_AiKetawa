<?php

namespace App\Services\Ai;

use App\Models\Token;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores bounded recent AI joke generations in Redis per subscriber_hash (multi-token shared)
 * with seamless fallback to token_id for anonymous tokens and Cache fallback in array test mode.
 */
class AiGenerationHistoryService
{
    public function ownerKey(Token $token): string
    {
        if (filled($token->subscriber_hash)) {
            return 'ai_history:sub:' . $token->subscriber_hash;
        }

        return 'ai_history:token:' . $token->id;
    }

    public function maxItems(): int
    {
        return max(1, min(50, (int) config('aiketawa.ai.history.max_items', 15)));
    }

    public function ttlSeconds(): int
    {
        $days = max(1, min(90, (int) config('aiketawa.ai.history.ttl_days', 14)));

        return $days * 86400;
    }

    /**
     * @return array<string, mixed>
     */
    public function push(
        Token $token,
        string $prompt,
        ?string $category,
        string $jokeContent,
        string $provider,
    ): array {
        $entry = [
            'id' => (string) Str::ulid(),
            'prompt' => mb_substr(trim($prompt), 0, 140),
            'category' => filled($category) ? mb_substr(trim((string) $category), 0, 64) : null,
            'joke' => $jokeContent,
            'provider' => $provider,
            'token_code' => $token->code,
            'created_at' => now()->toIso8601String(),
        ];

        $key = $this->ownerKey($token);
        $max = $this->maxItems();
        $ttl = $this->ttlSeconds();

        if ($redis = $this->redisConnection()) {
            try {
                $encoded = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $redis->lpush($key, [$encoded]);
                $redis->ltrim($key, 0, $max - 1);
                $redis->expire($key, $ttl);

                return $entry;
            } catch (Throwable) {
                // Fall back to default Cache store if Redis is temporarily unreachable
            }
        }

        $items = $this->listFromFallbackCache($key);
        array_unshift($items, $entry);
        $items = array_slice($items, 0, $max);
        Cache::put($key, $items, $ttl);

        return $entry;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Token $token, ?int $limit = null): array
    {
        $max = min($this->maxItems(), max(1, $limit ?? $this->maxItems()));
        $key = $this->ownerKey($token);

        if ($redis = $this->redisConnection()) {
            try {
                $rawItems = $redis->lrange($key, 0, $max - 1);
                if (is_array($rawItems)) {
                    $decoded = [];
                    foreach ($rawItems as $raw) {
                        if (! is_string($raw) || $raw === '') {
                            continue;
                        }
                        $parsed = json_decode($raw, true);
                        if (is_array($parsed) && isset($parsed['joke'])) {
                            $decoded[] = $parsed;
                        }
                    }

                    return $decoded;
                }
            } catch (Throwable) {
                // Fall back to default Cache store
            }
        }

        return array_slice($this->listFromFallbackCache($key), 0, $max);
    }

    public function clear(Token $token): void
    {
        $this->clearByKey($this->ownerKey($token));
    }

    public function clearBySubscriberHash(string $subscriberHash): void
    {
        if (trim($subscriberHash) === '') {
            return;
        }

        $this->clearByKey('ai_history:sub:' . $subscriberHash);
    }

    private function clearByKey(string $key): void
    {
        if ($redis = $this->redisConnection()) {
            try {
                $redis->del([$key]);
            } catch (Throwable) {
                // Ignore transient Redis error
            }
        }

        Cache::forget($key);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listFromFallbackCache(string $key): array
    {
        $cached = Cache::get($key, []);

        return is_array($cached) ? array_values($cached) : [];
    }

    private function redisConnection(): ?Connection
    {
        if (config('cache.default') !== 'redis') {
            return null;
        }

        try {
            $connectionName = (string) config('cache.stores.redis.connection', 'cache');

            return Redis::connection($connectionName);
        } catch (Throwable) {
            return null;
        }
    }
}
