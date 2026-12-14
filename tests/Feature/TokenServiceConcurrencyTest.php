<?php

namespace Tests\Feature;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Exceptions\TokenUnavailableException;
use App\Services\Token\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TokenServiceConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_creates_safe_code_without_ambiguous_characters_and_enforces_idempotency(): void
    {
        $service = app(TokenService::class);

        $token = $service->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::PaymentGateway,
            referenceId: 'ORD-9001',
        );

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10,12}$/', $token->code);
        $this->assertSame(TokenStatus::Active, $token->status);

        $duplicate = $service->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::PaymentGateway,
            referenceId: 'ORD-9001',
        );
        $this->assertSame($token->id, $duplicate->id);

        $otherTrigger = $service->generate(
            maxUses: 3,
            sourceTrigger: SourceTrigger::Promo,
            referenceId: 'ORD-9001',
        );
        $this->assertNotSame($token->id, $otherTrigger->id);
    }

    public function test_reserve_and_refund_quota_maintain_status_transitions(): void
    {
        $service = app(TokenService::class);
        $token = $service->generate(maxUses: 2);

        $first = $service->reserveQuota(strtolower($token->code));
        $this->assertSame(1, $first->used_count);
        $this->assertSame(TokenStatus::Active, $first->status);

        $second = $service->reserveQuota($token->code);
        $this->assertSame(2, $second->used_count);
        $this->assertSame(TokenStatus::Exhausted, $second->status);

        // Refund restores active status and quota
        $service->refundQuota($token->id);
        $token->refresh();
        $this->assertSame(1, $token->used_count);
        $this->assertSame(TokenStatus::Active, $token->status);

        // Re-exhaust and verify 3rd reservation throws
        $service->reserveQuota($token->code);
        $this->expectException(TokenUnavailableException::class);
        $service->reserveQuota($token->code);
    }

    public function test_with_token_lock_blocks_concurrent_requests_and_releases_in_finally(): void
    {
        $service = app(TokenService::class);
        $token = $service->generate(maxUses: 3);

        $lock = Cache::lock("lock:token_use:{$token->code}", 40);
        $this->assertTrue($lock->get());

        try {
            $this->expectException(TokenUnavailableException::class);
            $service->withTokenLock($token->code, fn () => 'never-reached');
        } finally {
            $lock->release();
        }

        // Now lock is free and callback runs
        $result = $service->withTokenLock($token->code, fn () => 'ok');
        $this->assertSame('ok', $result);
    }

    public function test_top_up_reset_and_expiration_sync(): void
    {
        $service = app(TokenService::class);
        $token = $service->generate(maxUses: 1);
        $service->reserveQuota($token->code);

        $toppedUp = $service->topUp($token->fresh(), 2, 'Bonus promo');
        $this->assertSame(3, $toppedUp->max_uses);
        $this->assertSame(TokenStatus::Active, $toppedUp->status);

        $reset = $service->resetQuota($toppedUp, 'Reset admin');
        $this->assertSame(0, $reset->used_count);

        $expiredToken = $service->generate(maxUses: 3, expiresAt: now()->subMinute());
        $synced = $service->findAndSyncExpiration($expiredToken->code);
        $this->assertSame(TokenStatus::Expired, $synced?->status);
    }
}
