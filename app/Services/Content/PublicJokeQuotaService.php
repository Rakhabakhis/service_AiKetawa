<?php

namespace App\Services\Content;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Enforces server-side daily/session joke read & category tab limits for unauthenticated
 * public visitors across both Web & stateless API routes without writing to PostgreSQL.
 */
class PublicJokeQuotaService
{
    public const string COOKIE_NAME = 'ak_visitor_id';

    public function __construct(
        private readonly SiteSettingService $settingService,
    ) {}

    public function limit(): int
    {
        return $this->settingService->getPublicJokeClickLimit();
    }

    public function categoryLimit(): int
    {
        return $this->settingService->getPublicCategoryClickLimit();
    }

    public function countMode(): string
    {
        return $this->settingService->getPublicJokeCountMode();
    }

    /**
     * @return array{limit: int, used: int, remaining: int, count_mode: string, unlocked_ids: list<int>}
     */
    public function status(Request $request): array
    {
        $limit = $this->limit();
        $mode = $this->countMode();
        $state = $this->readState($this->cacheKey($request, 'pub_joke_quota'));
        $used = min($limit, $state['clicks']);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'count_mode' => $mode,
            'unlocked_ids' => $state['unlocked_ids'],
        ];
    }

    /**
     * @return array{allowed: bool, limit: int, used: int, remaining: int, count_mode: string, unlocked_ids: list<int>}
     */
    public function attemptAccess(Request $request, int $jokeId): array
    {
        return $this->attemptSlot(
            cacheKey: $this->cacheKey($request, 'pub_joke_quota'),
            itemId: $jokeId,
            limit: $this->limit(),
            mode: $this->countMode(),
        );
    }

    /**
     * @return array{limit: int, used: int, remaining: int, unlocked_ids: list<int>}
     */
    public function categoryStatus(Request $request): array
    {
        $limit = $this->categoryLimit();
        $state = $this->readState($this->cacheKey($request, 'pub_cat_quota'));
        $used = min($limit, $state['clicks']);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'unlocked_ids' => $state['unlocked_ids'],
        ];
    }

    /**
     * Ensures the initial landing category counts once (when no categories are unlocked yet and limit >= 1)
     * so public visitors can browse the initial category plus up to (limit - 1) additional category tabs.
     *
     * @return array{limit: int, used: int, remaining: int, unlocked_ids: list<int>}
     */
    public function ensureInitialCategory(Request $request, ?int $defaultCategoryId): array
    {
        $limit = $this->categoryLimit();
        $key = $this->cacheKey($request, 'pub_cat_quota');
        $state = $this->readState($key);

        if ($limit >= 1 && $defaultCategoryId !== null && $defaultCategoryId > 0 && $state['unlocked_ids'] === [] && $state['clicks'] === 0) {
            $state = [
                'clicks' => 1,
                'unlocked_ids' => [$defaultCategoryId],
            ];
            Cache::put($key, $state, now()->endOfDay());
        }

        $used = min($limit, $state['clicks']);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'unlocked_ids' => $state['unlocked_ids'],
        ];
    }

    /**
     * @return array{allowed: bool, limit: int, used: int, remaining: int, count_mode: string, unlocked_ids: list<int>}
     */
    public function attemptCategoryAccess(Request $request, int $categoryId): array
    {
        return $this->attemptSlot(
            cacheKey: $this->cacheKey($request, 'pub_cat_quota'),
            itemId: $categoryId,
            limit: $this->categoryLimit(),
            mode: 'unique_jokes',
        );
    }

    /**
     * @return array{id: string, cookie: ?Cookie}
     */
    public function resolveOrCreateVisitorId(Request $request): array
    {
        $existing = $request->cookie(self::COOKIE_NAME);
        if (is_string($existing) && preg_match('/^[a-zA-Z0-9]{16,64}$/', $existing) === 1) {
            return ['id' => $existing, 'cookie' => null];
        }

        $newId = Str::random(32);
        $isSecure = app()->isProduction() || $request->isSecure();
        $cookie = cookie()->make(
            name: self::COOKIE_NAME,
            value: $newId,
            minutes: 60 * 24 * 30,
            path: '/',
            domain: config('session.domain'),
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );

        $request->cookies->set(self::COOKIE_NAME, $newId);

        return ['id' => $newId, 'cookie' => $cookie];
    }

    /**
     * @return array{allowed: bool, limit: int, used: int, remaining: int, count_mode: string, unlocked_ids: list<int>}
     */
    private function attemptSlot(string $cacheKey, int $itemId, int $limit, string $mode): array
    {
        $state = $this->readState($cacheKey);

        if ($limit <= 0) {
            return [
                'allowed' => false,
                'limit' => 0,
                'used' => 0,
                'remaining' => 0,
                'count_mode' => $mode,
                'unlocked_ids' => [],
            ];
        }

        if ($mode === 'unique_jokes' && in_array($itemId, $state['unlocked_ids'], true)) {
            $used = min($limit, $state['clicks']);

            return [
                'allowed' => true,
                'limit' => $limit,
                'used' => $used,
                'remaining' => max(0, $limit - $used),
                'count_mode' => $mode,
                'unlocked_ids' => $state['unlocked_ids'],
            ];
        }

        if ($state['clicks'] >= $limit) {
            return [
                'allowed' => false,
                'limit' => $limit,
                'used' => $limit,
                'remaining' => 0,
                'count_mode' => $mode,
                'unlocked_ids' => $state['unlocked_ids'],
            ];
        }

        $state['clicks'] += 1;
        if (! in_array($itemId, $state['unlocked_ids'], true)) {
            $state['unlocked_ids'][] = $itemId;
        }

        Cache::put($cacheKey, $state, now()->endOfDay());

        $used = min($limit, $state['clicks']);

        return [
            'allowed' => true,
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'count_mode' => $mode,
            'unlocked_ids' => $state['unlocked_ids'],
        ];
    }

    /**
     * @return array{clicks: int, unlocked_ids: list<int>}
     */
    private function readState(string $cacheKey): array
    {
        $raw = Cache::get($cacheKey);
        if (! is_array($raw)) {
            return ['clicks' => 0, 'unlocked_ids' => []];
        }

        $clicks = max(0, (int) ($raw['clicks'] ?? 0));
        $ids = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            is_array($raw['unlocked_ids'] ?? null) ? $raw['unlocked_ids'] : [],
        )));

        return [
            'clicks' => $clicks,
            'unlocked_ids' => $ids,
        ];
    }

    private function cacheKey(Request $request, string $prefix): string
    {
        $cookieId = $request->cookie(self::COOKIE_NAME);
        $seed = (is_string($cookieId) && $cookieId !== '')
            ? ('ck:' . $cookieId)
            : ('ip:' . (string) $request->ip());

        $visitorHash = hash_hmac('sha256', $seed, (string) config('app.key'));
        $today = now()->format('Y-m-d');

        return "{$prefix}:{$today}:{$visitorHash}";
    }
}
