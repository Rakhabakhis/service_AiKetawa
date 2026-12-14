<?php

namespace App\Services\Ai;

use App\Models\AiApiKey;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves AI API keys from encrypted PostgreSQL records first, falling back to .env keys.
 * Plaintext API keys are never cached in Redis; only cooldown flags and round-robin counters use Redis.
 */
class AiKeyPoolService
{
    private const array COOLDOWN_ERROR_CODES = [
        'rate_limited',
        'http_401',
        'http_403',
        'http_429',
        'timeout',
    ];

    /**
     * @return array<int, array{db_id: ?int, api_key: string, model: ?string, base_url: ?string, cooldown_key: string}>
     */
    public function getCandidates(string $provider): array
    {
        $candidates = [];

        $dbKeys = AiApiKey::query()
            ->where('provider', $provider)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('cooldown_until')->orWhere('cooldown_until', '<=', now());
            })
            ->orderBy('priority')
            ->orderBy('usage_count')
            ->orderBy('id')
            ->get();

        foreach ($dbKeys as $record) {
            $cooldownKey = $this->dbCooldownKey($record->id);
            if (Cache::has($cooldownKey)) {
                continue;
            }

            $decrypted = (string) $record->api_key;
            if ($decrypted === '') {
                continue;
            }

            $candidates[] = [
                'db_id' => $record->id,
                'api_key' => $decrypted,
                'model' => $record->model ? trim($record->model) : null,
                'base_url' => $record->base_url ? rtrim(trim($record->base_url), '/') : null,
                'cooldown_key' => $cooldownKey,
            ];
        }

        foreach ($this->getRotatedEnvKeys($provider) as $envKey) {
            $cooldownKey = $this->envCooldownKey($provider, $envKey);
            if (Cache::has($cooldownKey)) {
                continue;
            }

            $candidates[] = [
                'db_id' => null,
                'api_key' => $envKey,
                'model' => null,
                'base_url' => null,
                'cooldown_key' => $cooldownKey,
            ];
        }

        return $candidates;
    }

    public function markSuccess(?int $dbKeyId): void
    {
        if ($dbKeyId === null) {
            return;
        }

        AiApiKey::query()
            ->whereKey($dbKeyId)
            ->update([
                'last_used_at' => now(),
                'last_error_code' => null,
            ]);

        AiApiKey::query()->whereKey($dbKeyId)->increment('usage_count');
    }

    public function markFailure(?int $dbKeyId, string $cooldownKey, ?string $errorCode): void
    {
        $shouldCooldown = $errorCode !== null && in_array($errorCode, self::COOLDOWN_ERROR_CODES, true);
        $cooldownSeconds = (int) config('aiketawa.ai.key_cooldown_seconds', 60);

        if ($shouldCooldown) {
            Cache::put($cooldownKey, 1, $cooldownSeconds);
        }

        if ($dbKeyId === null) {
            return;
        }

        $updates = ['last_error_code' => $errorCode];
        if ($shouldCooldown) {
            $updates['cooldown_until'] = now()->addSeconds($cooldownSeconds);
        }

        AiApiKey::query()->whereKey($dbKeyId)->update($updates);
    }

    public function clearCooldown(AiApiKey $record): void
    {
        Cache::forget($this->dbCooldownKey($record->id));

        $record->cooldown_until = null;
        $record->last_error_code = null;
        $record->save();
    }

    public function dbCooldownKey(int $id): string
    {
        return "ai:key_cooldown:db:{$id}";
    }

    private function envCooldownKey(string $provider, string $key): string
    {
        return "ai:key_cooldown:env:{$provider}:" . sha1($key);
    }

    /**
     * @return array<int, string>
     */
    private function getRotatedEnvKeys(string $provider): array
    {
        $multiRaw = (string) config("aiketawa.ai.providers.{$provider}.api_keys", '');
        $singleRaw = (string) config("aiketawa.ai.providers.{$provider}.api_key", '');

        $keys = array_values(array_unique(array_filter(array_map(
            static fn (string $item): string => trim($item),
            [
                ...explode(',', $multiRaw),
                $singleRaw,
            ],
        ))));

        $count = count($keys);
        if ($count <= 1) {
            return $keys;
        }

        $cursor = (int) Cache::increment("ai:env_rr:{$provider}");
        $offset = $cursor % $count;

        return [
            ...array_slice($keys, $offset),
            ...array_slice($keys, 0, $offset),
        ];
    }
}
