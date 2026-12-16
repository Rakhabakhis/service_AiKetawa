<?php

namespace App\Services\Token;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Exceptions\TokenUnavailableException;
use App\Models\Token;
use App\Services\Content\SiteSettingService;
use App\Services\Leaderboard\LeaderboardService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Single source of truth for token generation, verification, quota reservation/refund, and admin mutations.
 */
class TokenService
{
    public function __construct(
        private readonly ?SiteSettingService $settingService = null,
    ) {}

    public function normalizeCode(string $rawCode): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($rawCode)) ?? '');
    }

    /**
     * Generates a new token or returns the existing one when (source_trigger, reference_id) already exists.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function generate(
        ?int $maxUses = null,
        SourceTrigger $sourceTrigger = SourceTrigger::Manual,
        ?CarbonInterface $expiresAt = null,
        ?string $referenceId = null,
        ?array $metadata = null,
        ?string $subscriberHash = null,
        ?string $subscriberLabel = null,
        ?string $vasTriggerCode = null,
        ?string $eventType = null,
        bool $revokePreviousForSubscriber = false,
        bool $useDefaultExpiry = true,
    ): Token {
        $settings = $this->settingService ?? app(SiteSettingService::class);
        $resolvedMaxUses = $maxUses ?? $settings->getDefaultTokenMaxUses();
        if ($resolvedMaxUses < 1) {
            throw new InvalidArgumentException('max_uses must be at least 1.');
        }

        $resolvedExpiresAt = $expiresAt;
        if ($resolvedExpiresAt === null && $useDefaultExpiry) {
            $defaultDays = $settings->getDefaultTokenExpiresDays();
            if ($defaultDays > 0) {
                $resolvedExpiresAt = now()->addDays($defaultDays);
            }
        }

        $normalizedRef = $referenceId !== null && trim($referenceId) !== ''
            ? trim($referenceId)
            : null;

        if ($normalizedRef !== null) {
            $existing = Token::query()
                ->where('source_trigger', $sourceTrigger)
                ->where('reference_id', $normalizedRef)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use (
            $resolvedMaxUses,
            $sourceTrigger,
            $resolvedExpiresAt,
            $normalizedRef,
            $metadata,
            $subscriberHash,
            $subscriberLabel,
            $vasTriggerCode,
            $eventType,
            $revokePreviousForSubscriber,
        ): Token {
            if ($normalizedRef !== null) {
                $existing = Token::query()
                    ->where('source_trigger', $sourceTrigger)
                    ->where('reference_id', $normalizedRef)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            if ($revokePreviousForSubscriber && filled($subscriberHash)) {
                $this->revokeActiveBySubscriberLocked($subscriberHash, 'Replaced by new renewal cycle token');
            }

            $code = $this->generateUniqueCode();

            $created = Token::query()->create([
                'code' => $code,
                'max_uses' => $resolvedMaxUses,
                'used_count' => 0,
                'status' => TokenStatus::Active,
                'source_trigger' => $sourceTrigger,
                'reference_id' => $normalizedRef,
                'subscriber_hash' => $subscriberHash,
                'subscriber_label' => $subscriberLabel,
                'vas_trigger_code' => $vasTriggerCode,
                'event_type' => $eventType,
                'metadata' => $metadata,
                'expires_at' => $resolvedExpiresAt,
            ]);

            if (filled($subscriberHash)) {
                DB::afterCommit(static function () use ($subscriberHash, $subscriberLabel): void {
                    app(LeaderboardService::class)->awardPoints(
                        subscriberHash: $subscriberHash,
                        subscriberLabel: $subscriberLabel,
                        points: (int) config('aiketawa.leaderboard.points_per_token_issue', 25),
                        tokensActivatedDelta: 1,
                    );
                });
            }

            return $created;
        });
    }

    /**
     * Extends expiry and refreshes quota on the subscriber's latest non-revoked token for renewal,
     * with transaction-level idempotency by reference_id. Falls back to creating a fresh token if none exists.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function extendOrIssueForSubscriber(
        string $subscriberHash,
        string $subscriberLabel,
        ?int $maxUses = null,
        SourceTrigger $sourceTrigger = SourceTrigger::Dcb,
        ?CarbonInterface $expiresAt = null,
        ?string $referenceId = null,
        ?string $vasTriggerCode = null,
        ?string $eventType = 'renewal',
        ?array $metadata = null,
        bool $useDefaultExpiry = true,
    ): array {
        $settings = $this->settingService ?? app(SiteSettingService::class);
        $resolvedMaxUses = $maxUses ?? $settings->getDefaultTokenMaxUses();
        $resolvedExpiresAt = $expiresAt;
        if ($resolvedExpiresAt === null && $useDefaultExpiry) {
            $defaultDays = $settings->getDefaultTokenExpiresDays();
            if ($defaultDays > 0) {
                $resolvedExpiresAt = now()->addDays($defaultDays);
            }
        }
        $normalizedRef = $referenceId !== null && trim($referenceId) !== '' ? trim($referenceId) : null;

        return DB::transaction(function () use (
            $subscriberHash,
            $subscriberLabel,
            $resolvedMaxUses,
            $sourceTrigger,
            $resolvedExpiresAt,
            $normalizedRef,
            $vasTriggerCode,
            $eventType,
            $metadata,
        ): array {
            if ($normalizedRef !== null) {
                $replay = Token::query()
                    ->where('source_trigger', $sourceTrigger)
                    ->where(function ($query) use ($normalizedRef): void {
                        $query->where('reference_id', $normalizedRef)
                            ->orWhereJsonContains('metadata->renewal_reference_ids', $normalizedRef);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($replay) {
                    return ['token' => $replay, 'idempotent_replay' => true, 'extended' => false];
                }
            }

            $existing = Token::query()
                ->where('subscriber_hash', $subscriberHash)
                ->where('status', '!=', TokenStatus::Revoked->value)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $existing) {
                $code = $this->generateUniqueCode();
                $fresh = Token::query()->create([
                    'code' => $code,
                    'max_uses' => $resolvedMaxUses,
                    'used_count' => 0,
                    'status' => TokenStatus::Active,
                    'source_trigger' => $sourceTrigger,
                    'reference_id' => $normalizedRef,
                    'subscriber_hash' => $subscriberHash,
                    'subscriber_label' => $subscriberLabel,
                    'vas_trigger_code' => $vasTriggerCode,
                    'event_type' => $eventType,
                    'metadata' => $metadata,
                    'expires_at' => $resolvedExpiresAt,
                ]);

                DB::afterCommit(static function () use ($subscriberHash, $subscriberLabel): void {
                    app(LeaderboardService::class)->awardPoints(
                        subscriberHash: $subscriberHash,
                        subscriberLabel: $subscriberLabel,
                        points: (int) config('aiketawa.leaderboard.points_per_token_issue', 25),
                        tokensActivatedDelta: 1,
                    );
                });

                return ['token' => $fresh, 'idempotent_replay' => false, 'extended' => false];
            }

            $meta = is_array($existing->metadata) ? $existing->metadata : [];
            $renewalRefs = is_array($meta['renewal_reference_ids'] ?? null) ? $meta['renewal_reference_ids'] : [];
            if ($normalizedRef !== null && ! in_array($normalizedRef, $renewalRefs, true)) {
                $renewalRefs[] = $normalizedRef;
            }
            $meta['renewal_reference_ids'] = array_slice($renewalRefs, -50);
            if (is_array($metadata)) {
                $meta['last_renewal_payload'] = $metadata;
            }

            $meta = $this->appendAuditEvent($meta, 'vas_renewal_extended', [
                'reference_id' => $normalizedRef,
                'trigger_code' => $vasTriggerCode,
                'new_max_uses' => $resolvedMaxUses,
            ]);

            $existing->used_count = 0;
            $existing->max_uses = $resolvedMaxUses;
            $existing->status = TokenStatus::Active;
            $existing->expires_at = $resolvedExpiresAt;
            $existing->subscriber_label = $subscriberLabel;
            if ($vasTriggerCode !== null) {
                $existing->vas_trigger_code = $vasTriggerCode;
            }
            $existing->event_type = $eventType;
            $existing->metadata = $meta;
            $existing->save();

            DB::afterCommit(static function () use ($subscriberHash, $subscriberLabel): void {
                app(LeaderboardService::class)->awardPoints(
                    subscriberHash: $subscriberHash,
                    subscriberLabel: $subscriberLabel,
                    points: (int) config('aiketawa.leaderboard.points_per_token_issue', 25),
                    tokensActivatedDelta: 1,
                );
            });

            return ['token' => $existing, 'idempotent_replay' => false, 'extended' => true];
        });
    }

    public function revokeActiveBySubscriber(string $subscriberHash, ?string $note = null): int
    {
        return DB::transaction(fn (): int => $this->revokeActiveBySubscriberLocked($subscriberHash, $note));
    }

    private function revokeActiveBySubscriberLocked(string $subscriberHash, ?string $note = null): int
    {
        $activeTokens = Token::query()
            ->where('subscriber_hash', $subscriberHash)
            ->where('status', TokenStatus::Active)
            ->lockForUpdate()
            ->get();

        foreach ($activeTokens as $token) {
            $token->status = TokenStatus::Revoked;
            $token->metadata = $this->appendAuditEvent($token->metadata, 'revoked_by_subscriber_event', [
                'note' => $note,
            ]);
            $token->save();
        }

        return $activeTokens->count();
    }

    public function findAndSyncExpiration(string $rawCode): ?Token
    {
        $code = $this->normalizeCode($rawCode);
        if ($code === '') {
            return null;
        }

        $token = Token::query()->where('code', $code)->first();
        if (! $token) {
            return null;
        }

        if ($this->reconcileStatus($token)) {
            $token->save();
        }

        return $token;
    }

    /**
     * Validates token existence, status, and expiration without consuming quota.
     *
     * @throws TokenUnavailableException
     */
    public function verify(string $rawCode): Token
    {
        $token = $this->findAndSyncExpiration($rawCode);

        if (! $token) {
            throw new TokenUnavailableException('Kode token tidak ditemukan. Periksa kembali kode Anda.', 'not_found', 404);
        }

        $this->assertStatusIsActive($token);

        return $token;
    }

    /**
     * Acquires a short-lived Redis atomic lock around AI generation to prevent concurrent double-clicks.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     *
     * @throws TokenUnavailableException
     */
    public function withTokenLock(string $rawCode, callable $callback): mixed
    {
        $code = $this->normalizeCode($rawCode);
        $ttl = (int) config('aiketawa.token.lock_ttl_seconds', 40);
        $lock = Cache::lock("lock:token_use:{$code}", $ttl);

        if (! $lock->get()) {
            throw new TokenUnavailableException(
                'Permintaan sebelumnya untuk token ini masih diproses. Tunggu beberapa detik ya.',
                'locked',
                429,
            );
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Reserves 1 AI quota inside a fast (<5ms) PostgreSQL row-locked transaction before calling external AI APIs.
     *
     * @throws TokenUnavailableException
     */
    public function reserveQuota(string $rawCode): Token
    {
        $code = $this->normalizeCode($rawCode);

        return DB::transaction(function () use ($code): Token {
            $token = Token::query()
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if (! $token) {
                throw new TokenUnavailableException('Kode token tidak ditemukan.', 'not_found', 404);
            }

            if ($this->reconcileStatus($token)) {
                $token->save();
            }

            $this->assertStatusIsActive($token);

            $token->used_count += 1;
            $token->last_used_at = now();
            $this->reconcileStatus($token);
            $token->save();

            return $token;
        });
    }

    /**
     * Compensating transaction: restores 1 reserved quota when AI providers fail or output is blocked.
     */
    public function refundQuota(int $tokenId): void
    {
        DB::transaction(function () use ($tokenId): void {
            $token = Token::query()
                ->whereKey($tokenId)
                ->lockForUpdate()
                ->first();

            if (! $token || $token->used_count <= 0) {
                return;
            }

            $token->used_count -= 1;
            $this->reconcileStatus($token);

            $token->save();
        });
    }

    public function topUp(
        Token $token,
        int $additionalUses,
        ?string $note = null,
        ?CarbonInterface $newExpiresAt = null,
        bool $clearExpiration = false,
    ): Token {
        if ($additionalUses < 1) {
            throw new InvalidArgumentException('Additional uses must be at least 1.');
        }

        return DB::transaction(function () use ($token, $additionalUses, $note, $newExpiresAt, $clearExpiration): Token {
            $locked = Token::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $locked->max_uses += $additionalUses;

            if ($clearExpiration) {
                $locked->expires_at = null;
            } elseif ($newExpiresAt !== null) {
                $locked->expires_at = $newExpiresAt;
            }

            $this->reconcileStatus($locked);

            $locked->metadata = $this->appendAuditEvent($locked->metadata, 'top_up', [
                'added_uses' => $additionalUses,
                'note' => $note,
                'new_expires_at' => $locked->expires_at?->toIso8601String(),
            ]);
            $locked->save();

            return $locked;
        });
    }

    public function resetQuota(
        Token $token,
        ?string $note = null,
        ?CarbonInterface $newExpiresAt = null,
        bool $clearExpiration = false,
    ): Token {
        return DB::transaction(function () use ($token, $note, $newExpiresAt, $clearExpiration): Token {
            $locked = Token::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $locked->used_count = 0;

            if ($clearExpiration) {
                $locked->expires_at = null;
            } elseif ($newExpiresAt !== null) {
                $locked->expires_at = $newExpiresAt;
            }

            $this->reconcileStatus($locked);

            $locked->metadata = $this->appendAuditEvent($locked->metadata, 'reset_quota', [
                'note' => $note,
                'new_expires_at' => $locked->expires_at?->toIso8601String(),
            ]);
            $locked->save();

            return $locked;
        });
    }

    public function revoke(Token $token, ?string $note = null): Token
    {
        return DB::transaction(function () use ($token, $note): Token {
            $locked = Token::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $locked->status = TokenStatus::Revoked;
            $locked->metadata = $this->appendAuditEvent($locked->metadata, 'revoked', [
                'note' => $note,
            ]);
            $locked->save();

            return $locked;
        });
    }

    /**
     * Single source of truth for deriving non-revoked token status from expires_at and quota usage.
     */
    private function reconcileStatus(Token $token): bool
    {
        if ($token->status === TokenStatus::Revoked) {
            return false;
        }

        $isExpired = $token->expires_at !== null && $token->expires_at->isPast();
        $nextStatus = match (true) {
            $isExpired => TokenStatus::Expired,
            $token->used_count >= $token->max_uses => TokenStatus::Exhausted,
            default => TokenStatus::Active,
        };

        if ($token->status === $nextStatus) {
            return false;
        }

        $token->status = $nextStatus;

        return true;
    }

    /**
     * @throws TokenUnavailableException
     */
    private function assertStatusIsActive(Token $token): void
    {
        match ($token->status) {
            TokenStatus::Active => null,
            TokenStatus::Exhausted => throw new TokenUnavailableException(
                'Kuota token Anda sudah habis (0 tersisa). Silakan aktifkan token baru.',
                'exhausted',
                403,
            ),
            TokenStatus::Expired => throw new TokenUnavailableException(
                'Masa berlaku token ini sudah kedaluwarsa.',
                'expired',
                403,
            ),
            TokenStatus::Revoked => throw new TokenUnavailableException(
                'Token ini telah dinonaktifkan oleh admin.',
                'revoked',
                403,
            ),
        };
    }

    private function generateUniqueCode(): string
    {
        $alphabet = (string) config('aiketawa.token.alphabet', 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
        $length = max(8, (int) config('aiketawa.token.code_length', 10));
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            if (! Token::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Failed to generate a unique token code after multiple attempts.');
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function appendAuditEvent(?array $metadata, string $action, array $payload): array
    {
        $metadata ??= [];
        $events = is_array($metadata['audit_events'] ?? null) ? $metadata['audit_events'] : [];
        $events[] = [
            'action' => $action,
            'at' => now()->toIso8601String(),
            ...array_filter($payload, static fn (mixed $value): bool => $value !== null),
        ];
        $metadata['audit_events'] = $events;

        return $metadata;
    }
}
