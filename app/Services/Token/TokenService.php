<?php

namespace App\Services\Token;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Exceptions\TokenUnavailableException;
use App\Models\Token;
use App\Services\Content\SiteSettingService;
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
    ): Token {
        $resolvedMaxUses = $maxUses ?? ($this->settingService ?? app(SiteSettingService::class))->getDefaultTokenMaxUses();
        if ($resolvedMaxUses < 1) {
            throw new InvalidArgumentException('max_uses must be at least 1.');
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

        return DB::transaction(function () use ($resolvedMaxUses, $sourceTrigger, $expiresAt, $normalizedRef, $metadata): Token {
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

            $code = $this->generateUniqueCode();

            return Token::query()->create([
                'code' => $code,
                'max_uses' => $resolvedMaxUses,
                'used_count' => 0,
                'status' => TokenStatus::Active,
                'source_trigger' => $sourceTrigger,
                'reference_id' => $normalizedRef,
                'metadata' => $metadata,
                'expires_at' => $expiresAt,
            ]);
        });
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

        if ($token->status === TokenStatus::Active && $token->expires_at?->isPast()) {
            $token->status = TokenStatus::Expired;
            $token->save();
        } elseif ($token->status === TokenStatus::Active && $token->used_count >= $token->max_uses) {
            $token->status = TokenStatus::Exhausted;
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

            if ($token->status === TokenStatus::Active && $token->expires_at?->isPast()) {
                $token->status = TokenStatus::Expired;
                $token->save();
            }

            $this->assertStatusIsActive($token);

            if ($token->used_count >= $token->max_uses) {
                $token->status = TokenStatus::Exhausted;
                $token->save();

                throw new TokenUnavailableException(
                    'Kuota token Anda sudah habis. Aktifkan token baru untuk lanjut Tanya AI.',
                    'exhausted',
                    403,
                );
            }

            $token->used_count += 1;
            $token->last_used_at = now();
            if ($token->used_count >= $token->max_uses) {
                $token->status = TokenStatus::Exhausted;
            }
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

            $notExpired = $token->expires_at === null || $token->expires_at->isFuture();
            if ($token->status === TokenStatus::Exhausted && $token->used_count < $token->max_uses && $notExpired) {
                $token->status = TokenStatus::Active;
            }

            $token->save();
        });
    }

    public function topUp(Token $token, int $additionalUses, ?string $note = null): Token
    {
        if ($additionalUses < 1) {
            throw new InvalidArgumentException('Additional uses must be at least 1.');
        }

        return DB::transaction(function () use ($token, $additionalUses, $note): Token {
            $locked = Token::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $locked->max_uses += $additionalUses;

            if ($locked->status === TokenStatus::Exhausted && ($locked->expires_at === null || $locked->expires_at->isFuture())) {
                $locked->status = TokenStatus::Active;
            }

            $locked->metadata = $this->appendAuditEvent($locked->metadata, 'top_up', [
                'added_uses' => $additionalUses,
                'note' => $note,
            ]);
            $locked->save();

            return $locked;
        });
    }

    public function resetQuota(Token $token, ?string $note = null): Token
    {
        return DB::transaction(function () use ($token, $note): Token {
            $locked = Token::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $locked->used_count = 0;

            if ($locked->status === TokenStatus::Exhausted && ($locked->expires_at === null || $locked->expires_at->isFuture())) {
                $locked->status = TokenStatus::Active;
            }

            $locked->metadata = $this->appendAuditEvent($locked->metadata, 'reset_quota', [
                'note' => $note,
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
