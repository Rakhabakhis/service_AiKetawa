<?php

namespace App\Services\Leaderboard;

use App\Models\LeaderboardScore;
use App\Models\Token;
use App\Services\Ai\ContentGuardrailService;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Dual-layer MSISDN/SHDC leaderboard:
 * - Source of truth in PostgreSQL (`leaderboard_scores`, 1 compact aggregate row per subscriber_hash per period)
 * - Fast O(log N) ranking & top-N reads via Redis Sorted Set (`ZSET`) with self-healing warm-up.
 */
class LeaderboardService
{
    public function isEnabled(): bool
    {
        return (bool) config('aiketawa.leaderboard.enabled', true);
    }

    public function currentPeriodKey(): string
    {
        return now()->format('Y-m');
    }

    public function zsetKey(string $periodKey): string
    {
        return "leaderboard:zset:{$periodKey}";
    }

    public function topCacheKey(string $periodKey, int $limit): string
    {
        return "leaderboard:top:{$periodKey}:{$limit}";
    }

    public function defaultNickname(string $subscriberHash): string
    {
        $adjectives = [
            'Sobat Receh',
            'Komika Kilat',
            'Jagoan Pantun',
            'Raja Ngakak',
            'Bintang Humor',
            'Si Paling Lucu',
            'Penikmat Tawa',
            'Sultan Ketawa',
        ];

        $idx = hexdec(substr($subscriberHash, 0, 2)) % count($adjectives);
        $tag = strtoupper(substr($subscriberHash, 2, 4));

        return "{$adjectives[$idx]} #{$tag}";
    }

    public function resolveDisplayName(?string $customName, string $subscriberHash): string
    {
        $trimmed = is_string($customName) ? trim($customName) : '';

        return $trimmed !== '' ? $trimmed : $this->defaultNickname($subscriberHash);
    }

    /**
     * @return array{ok: bool, message: string, display_name?: string}
     */
    public function updateDisplayName(string $subscriberHash, string $rawName): array
    {
        if (trim($subscriberHash) === '') {
            return [
                'ok' => false,
                'message' => 'Token ini belum terhubung ke profil subscriber.',
            ];
        }

        $clean = trim(preg_replace('/\s+/', ' ', $rawName) ?? '');

        if (mb_strlen($clean) < 3 || mb_strlen($clean) > 20) {
            return [
                'ok' => false,
                'message' => 'Nama panggilan harus terdiri dari 3–20 karakter.',
            ];
        }

        if (preg_match('/^[a-zA-Z0-9 _.-]+$/', $clean) !== 1) {
            return [
                'ok' => false,
                'message' => 'Nama panggilan hanya boleh berisi huruf, angka, spasi, titik, strip, atau underscore.',
            ];
        }

        if (preg_match('/(?:\d[\s.-]*){6,}/', $clean) === 1) {
            return [
                'ok' => false,
                'message' => 'Demi privasi, nama panggilan tidak boleh menyerupai nomor HP.',
            ];
        }

        if (! app(ContentGuardrailService::class)->passesPreFilter($clean)) {
            return [
                'ok' => false,
                'message' => 'Nama panggilan mengandung kata yang tidak diizinkan.',
            ];
        }

        LeaderboardScore::query()
            ->where('subscriber_hash', $subscriberHash)
            ->update([
                'display_name' => $clean,
                'updated_at' => now(),
            ]);

        $this->invalidateTopCaches($this->currentPeriodKey());

        return [
            'ok' => true,
            'message' => 'Nama panggilan leaderboard berhasil disimpan.',
            'display_name' => $clean,
        ];
    }

    public function awardPoints(
        string $subscriberHash,
        ?string $subscriberLabel,
        int $points,
        int $aiPromptsDelta = 0,
        int $tokensActivatedDelta = 0,
        int $quizzesCompletedDelta = 0,
        ?string $periodKey = null,
    ): void {
        if (! $this->isEnabled() || trim($subscriberHash) === '') {
            return;
        }

        if ($points <= 0 && $aiPromptsDelta <= 0 && $tokensActivatedDelta <= 0 && $quizzesCompletedDelta <= 0) {
            return;
        }

        $period = $periodKey ?? $this->currentPeriodKey();
        $label = filled($subscriberLabel)
            ? mb_substr(trim((string) $subscriberLabel), 0, 64)
            : ('Sub-' . strtoupper(substr($subscriberHash, 0, 6)));

        $existingDisplayName = LeaderboardScore::query()
            ->where('subscriber_hash', $subscriberHash)
            ->whereNotNull('display_name')
            ->orderByDesc('id')
            ->value('display_name');

        $displayName = $this->resolveDisplayName(
            is_string($existingDisplayName) ? $existingDisplayName : null,
            $subscriberHash,
        );

        $now = now();
        $safePoints = max(0, $points);
        $safeAi = max(0, $aiPromptsDelta);
        $safeTokens = max(0, $tokensActivatedDelta);
        $safeQuizzes = max(0, $quizzesCompletedDelta);

        DB::statement(
            'INSERT INTO leaderboard_scores (period_key, subscriber_hash, subscriber_label, display_name, total_points, ai_prompts_count, tokens_activated_count, quizzes_completed_count, last_activity_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (period_key, subscriber_hash)
             DO UPDATE SET
                 subscriber_label = EXCLUDED.subscriber_label,
                 display_name = COALESCE(NULLIF(leaderboard_scores.display_name, \'\'), EXCLUDED.display_name),
                 total_points = leaderboard_scores.total_points + EXCLUDED.total_points,
                 ai_prompts_count = leaderboard_scores.ai_prompts_count + EXCLUDED.ai_prompts_count,
                 tokens_activated_count = leaderboard_scores.tokens_activated_count + EXCLUDED.tokens_activated_count,
                 quizzes_completed_count = leaderboard_scores.quizzes_completed_count + EXCLUDED.quizzes_completed_count,
                 last_activity_at = EXCLUDED.last_activity_at,
                 updated_at = EXCLUDED.updated_at',
            [
                $period,
                $subscriberHash,
                $label,
                $displayName,
                $safePoints,
                $safeAi,
                $safeTokens,
                $safeQuizzes,
                $now,
                $now,
                $now,
            ],
        );

        $this->syncRedisAfterAward($period, $subscriberHash, $safePoints);
        $this->invalidateTopCaches($period);
    }

    /**
     * Awards quiz completion points at most once per subscriber per quiz slug per day.
     *
     * @return array{awarded: bool, points: int, reason: string}
     */
    public function recordQuizCompletion(?Token $token, string $quizSlug): array
    {
        if (! $this->isEnabled()) {
            return ['awarded' => false, 'points' => 0, 'reason' => 'leaderboard_disabled'];
        }

        if (! $token || ! filled($token->subscriber_hash)) {
            return ['awarded' => false, 'points' => 0, 'reason' => 'no_subscriber_identity'];
        }

        $today = now()->format('Y-m-d');
        $dedupeKey = "leaderboard:quiz_claimed:{$today}:{$token->subscriber_hash}:{$quizSlug}";

        if (! Cache::add($dedupeKey, 1, now()->endOfDay())) {
            return ['awarded' => false, 'points' => 0, 'reason' => 'already_claimed_today'];
        }

        $points = max(1, (int) config('aiketawa.leaderboard.points_per_quiz', 15));

        $this->awardPoints(
            subscriberHash: (string) $token->subscriber_hash,
            subscriberLabel: $token->subscriber_label,
            points: $points,
            quizzesCompletedDelta: 1,
        );

        return ['awarded' => true, 'points' => $points, 'reason' => 'awarded'];
    }

    /**
     * Returns public-safe leaderboard rows (never exposing subscriber_hash).
     *
     * @return list<array<string, mixed>>
     */
    public function getTopLeaderboard(
        ?int $limit = null,
        ?string $periodKey = null,
        ?string $viewerSubscriberHash = null,
    ): array {
        if (! $this->isEnabled()) {
            return [];
        }

        $period = $periodKey ?? $this->currentPeriodKey();
        $resolvedLimit = max(1, min(50, $limit ?? (int) config('aiketawa.leaderboard.top_limit', 10)));

        $entries = Cache::remember(
            $this->topCacheKey($period, $resolvedLimit),
            now()->addSeconds(15),
            fn (): array => $this->fetchTopFromRedisOrDatabase($period, $resolvedLimit),
        );

        return array_map(static function (array $row) use ($viewerSubscriberHash): array {
            $isMe = filled($viewerSubscriberHash)
                && isset($row['_hash'])
                && hash_equals((string) $row['_hash'], (string) $viewerSubscriberHash);

            return [
                'rank' => $row['rank'],
                'display_name' => $row['display_name'],
                'total_points' => $row['total_points'],
                'ai_prompts_count' => $row['ai_prompts_count'],
                'tokens_activated_count' => $row['tokens_activated_count'],
                'quizzes_completed_count' => $row['quizzes_completed_count'],
                'is_me' => $isMe,
            ];
        }, $entries);
    }

    public function getTotalParticipants(?string $periodKey = null): int
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        $period = $periodKey ?? $this->currentPeriodKey();

        return (int) Cache::remember(
            "leaderboard:participants:{$period}",
            now()->addSeconds(30),
            fn (): int => LeaderboardScore::query()->where('period_key', $period)->count(),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSubscriberSummary(?string $subscriberHash, ?string $periodKey = null): ?array
    {
        if (! $this->isEnabled() || ! filled($subscriberHash)) {
            return null;
        }

        $period = $periodKey ?? $this->currentPeriodKey();
        $row = LeaderboardScore::query()
            ->where('period_key', $period)
            ->where('subscriber_hash', $subscriberHash)
            ->first();

        if (! $row) {
            return null;
        }

        $rank = null;
        if ($redis = $this->redisConnection()) {
            try {
                $zsetKey = $this->zsetKey($period);
                if (! $redis->exists($zsetKey)) {
                    $this->warmRedisZset($period, $redis);
                }
                $zeroBased = $redis->zrevrank($zsetKey, (string) $subscriberHash);
                if (is_int($zeroBased) || is_numeric($zeroBased)) {
                    $rank = ((int) $zeroBased) + 1;
                }
            } catch (Throwable) {
                $rank = null;
            }
        }

        if ($rank === null) {
            $higherCount = LeaderboardScore::query()
                ->where('period_key', $period)
                ->where('total_points', '>', $row->total_points)
                ->count();
            $rank = $higherCount + 1;
        }

        return [
            'period_key' => $period,
            'rank' => $rank,
            'display_name' => $this->resolveDisplayName($row->display_name, (string) $row->subscriber_hash),
            'total_points' => (int) $row->total_points,
            'ai_prompts_count' => (int) $row->ai_prompts_count,
            'tokens_activated_count' => (int) $row->tokens_activated_count,
            'quizzes_completed_count' => (int) $row->quizzes_completed_count,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchTopFromRedisOrDatabase(string $period, int $limit): array
    {
        if ($redis = $this->redisConnection()) {
            try {
                $zsetKey = $this->zsetKey($period);
                if (! $redis->exists($zsetKey)) {
                    $this->warmRedisZset($period, $redis);
                }

                $hashes = $redis->zrevrange($zsetKey, 0, $limit - 1);
                if (is_array($hashes) && $hashes !== []) {
                    $rowsByHash = LeaderboardScore::query()
                        ->where('period_key', $period)
                        ->whereIn('subscriber_hash', $hashes)
                        ->get()
                        ->keyBy('subscriber_hash');

                    $result = [];
                    $rank = 1;
                    foreach ($hashes as $hash) {
                        $row = $rowsByHash->get($hash);
                        if (! $row) {
                            continue;
                        }
                        $result[] = [
                            '_hash' => $row->subscriber_hash,
                            'rank' => $rank++,
                            'display_name' => $this->resolveDisplayName($row->display_name, (string) $row->subscriber_hash),
                            'total_points' => (int) $row->total_points,
                            'ai_prompts_count' => (int) $row->ai_prompts_count,
                            'tokens_activated_count' => (int) $row->tokens_activated_count,
                            'quizzes_completed_count' => (int) $row->quizzes_completed_count,
                        ];
                    }

                    if ($result !== []) {
                        return $result;
                    }
                }
            } catch (Throwable) {
                // Fall back to database ordering
            }
        }

        $rows = LeaderboardScore::query()
            ->where('period_key', $period)
            ->orderByDesc('total_points')
            ->orderBy('last_activity_at')
            ->limit($limit)
            ->get();

        $result = [];
        $rank = 1;
        foreach ($rows as $row) {
            $result[] = [
                '_hash' => $row->subscriber_hash,
                'rank' => $rank++,
                'display_name' => $this->resolveDisplayName($row->display_name, (string) $row->subscriber_hash),
                'total_points' => (int) $row->total_points,
                'ai_prompts_count' => (int) $row->ai_prompts_count,
                'tokens_activated_count' => (int) $row->tokens_activated_count,
                'quizzes_completed_count' => (int) $row->quizzes_completed_count,
            ];
        }

        return $result;
    }

    private function syncRedisAfterAward(string $period, string $subscriberHash, int $pointsDelta): void
    {
        $redis = $this->redisConnection();
        if (! $redis) {
            return;
        }

        try {
            $zsetKey = $this->zsetKey($period);
            if ($redis->exists($zsetKey)) {
                if ($pointsDelta > 0) {
                    $redis->zincrby($zsetKey, $pointsDelta, $subscriberHash);
                }
                $redis->expire($zsetKey, 45 * 86400);

                return;
            }

            $this->warmRedisZset($period, $redis);
        } catch (Throwable) {
            // PostgreSQL remains source of truth if Redis is unavailable
        }
    }

    private function warmRedisZset(string $period, Connection $redis): void
    {
        $zsetKey = $this->zsetKey($period);

        LeaderboardScore::query()
            ->where('period_key', $period)
            ->select(['id', 'subscriber_hash', 'total_points'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($redis, $zsetKey): void {
                $redis->pipeline(function ($pipe) use ($rows, $zsetKey): void {
                    foreach ($rows as $row) {
                        $pipe->zadd($zsetKey, (float) $row->total_points, (string) $row->subscriber_hash);
                    }
                });
            });

        if ($redis->exists($zsetKey)) {
            $redis->expire($zsetKey, 45 * 86400);
        }
    }

    private function invalidateTopCaches(string $period): void
    {
        Cache::forget("leaderboard:participants:{$period}");

        foreach ([5, 10, 15, 20, 25, 50, (int) config('aiketawa.leaderboard.top_limit', 10)] as $limit) {
            Cache::forget($this->topCacheKey($period, $limit));
        }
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
