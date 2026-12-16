<?php

namespace Tests\Feature;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Exceptions\TokenUnavailableException;
use App\Models\SiteSetting;
use App\Models\Token;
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

    public function test_dynamic_default_token_quota_applies_only_to_newly_generated_tokens(): void
    {
        $service = app(TokenService::class);

        // Existing token stays immutable at 3 even when used 3/3 and default drops to 2
        $legacyToken = $service->generate();
        $this->assertSame(3, $legacyToken->max_uses);
        $service->reserveQuota($legacyToken->code);
        $service->reserveQuota($legacyToken->code);
        $service->reserveQuota($legacyToken->code);

        SiteSetting::query()->updateOrCreate(
            ['key' => 'token_default_max_uses'],
            ['value' => '2'],
        );

        $twoUseToken = $service->generate();
        $this->assertSame(2, $twoUseToken->max_uses);
        $this->assertSame(3, $legacyToken->fresh()->max_uses);
        $this->assertSame(TokenStatus::Exhausted, $legacyToken->fresh()->status);

        SiteSetting::query()->updateOrCreate(
            ['key' => 'token_default_max_uses'],
            ['value' => '10'],
        );

        $tenUseToken = $service->generate();
        $this->assertSame(10, $tenUseToken->max_uses);
    }

    public function test_reset_and_top_up_reconcile_expired_or_inconsistent_exhausted_tokens(): void
    {
        $service = app(TokenService::class);

        // Simulate token that exhausted then passed expires_at
        $token = $service->generate(maxUses: 1, expiresAt: now()->subHour());
        Token::query()->whereKey($token->id)->update([
            'used_count' => 1,
            'status' => TokenStatus::Exhausted->value,
        ]);

        // Resetting without extending expiry must reconcile status to Expired (never stay Exhausted at 0/1)
        $resetExpired = $service->resetQuota($token->fresh(), 'Reset tanpa perpanjang');
        $this->assertSame(0, $resetExpired->used_count);
        $this->assertSame(TokenStatus::Expired, $resetExpired->status);

        // Resetting WITH expiry extension revives token to Active immediately
        $revived = $service->resetQuota($resetExpired, 'Reset +2 hari', now()->addDays(2));
        $this->assertSame(0, $revived->used_count);
        $this->assertSame(TokenStatus::Active, $revived->status);
        $this->assertSame($token->code, $service->verify($token->code)->code);

        // Self-healing: if a DB row has status=exhausted while used_count < max_uses and valid expiry, findAndSyncExpiration heals it
        Token::query()->whereKey($token->id)->update([
            'used_count' => 0,
            'status' => TokenStatus::Exhausted->value,
            'expires_at' => now()->addDay(),
        ]);
        $healed = $service->findAndSyncExpiration($token->code);
        $this->assertSame(TokenStatus::Active, $healed?->status);
    }

    public function test_default_token_expiry_defaults_to_one_day_and_respects_cms_setting(): void
    {
        $service = app(TokenService::class);

        $defaultToken = $service->generate();
        $this->assertNotNull($defaultToken->expires_at);
        $this->assertTrue($defaultToken->expires_at->isBetween(now()->addHours(23), now()->addHours(25)));

        SiteSetting::query()->updateOrCreate(
            ['key' => 'token_default_expires_days'],
            ['value' => '5'],
        );
        app(\App\Services\Content\SiteSettingService::class)->invalidate();

        $fiveDayToken = $service->generate();
        $this->assertNotNull($fiveDayToken->expires_at);
        $this->assertTrue($fiveDayToken->expires_at->isBetween(now()->addDays(4)->addHours(23), now()->addDays(5)->addHour()));

        SiteSetting::query()->updateOrCreate(
            ['key' => 'token_default_expires_days'],
            ['value' => '0'],
        );
        app(\App\Services\Content\SiteSettingService::class)->invalidate();

        $unlimitedToken = $service->generate();
        $this->assertNull($unlimitedToken->expires_at);
    }
}
